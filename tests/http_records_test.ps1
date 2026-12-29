$ErrorActionPreference = 'Stop'
$base = 'http://localhost/web-nfu/api'
$initial = Invoke-RestMethod "$base/dashboard.php" -SessionVariable session
$headers = @{'X-CSRF-Token'=$initial.csrf}
$tag = 'CODEX-CRUD-TEST-' + [guid]::NewGuid().ToString('N').Substring(0,10)
$created = [System.Collections.Generic.List[object]]::new()
function Send-Record($payload) {
 $body = [Text.Encoding]::UTF8.GetBytes(($payload | ConvertTo-Json -Depth 10 -Compress))
 Invoke-RestMethod "$base/records.php" -Method Post -WebSession $session -Headers $headers -ContentType 'application/json; charset=utf-8' -Body $body
}
function New-TestRecord($table,$values) {
 $response = Send-Record @{table=$table; action='create'; values=$values}
 if (!$response.success) { throw 'Create failed' }
 $entry = @{table=$table; row=$response.record; deleted=$false}
 $created.Add($entry)
 return $entry
}
function Assert-Status($payload,$expected) {
 try { Send-Record $payload | Out-Null; throw "Expected HTTP $expected" }
 catch {
  if (!$_.Exception.Response -or [int]$_.Exception.Response.StatusCode -ne $expected) { throw }
 }
}
try {
 try { Invoke-WebRequest "$base/records.php" -Method Post -ContentType 'application/json' -Body '{}' -ErrorAction Stop | Out-Null; throw 'Missing CSRF accepted' }
 catch { if (!$_.Exception.Response -or [int]$_.Exception.Response.StatusCode -ne 403) { throw } }
 Assert-Status @{table='machine_models';action='create';values=@{name=''}} 422
 $model = New-TestRecord 'machine_models' @{name=$tag}
 $machine = New-TestRecord 'machines' @{name=$tag;machine_model_id=$model.row.id}
 $process = New-TestRecord 'processes' @{name=$tag;standard_hours='1.25'}
 $production = New-TestRecord 'production_records' @{machine_id=$machine.row.id;process_id=$process.row.id;notes='中文 HTTP 測試';status='已上線'}
 $precision = New-TestRecord 'cnc_compensation_records' @{cnc_name=$tag;alpha_one_id=$tag;forth_new_compensate_1='-0.0136'}
 $status = New-TestRecord 'cnc_status_logs' @{cnc_num=$tag;status='Idle';interval_minutes=0;end_time='43:47.9'}
 foreach ($entry in $created) {
  $fields = @{}
  foreach ($field in $initial.schema.($entry.table).PSObject.Properties.Name) { $fields[$field]=$entry.row.$field }
  if ($fields.ContainsKey('name')) { $fields.name = $tag + '-updated' }
  elseif ($entry.table -eq 'production_records') { $fields.notes = '中文更新已儲存'; $fields.status = '已完成' }
  elseif ($entry.table -eq 'cnc_compensation_records') { $fields.forth_new_compensate_1 = '-0.0242' }
  else { $fields.status = 'Offline' }
  $previous = $entry.row
  $entry.row = (Send-Record @{table=$entry.table;action='update';id=$previous.id;version=$previous._version;values=$fields}).record
  Assert-Status @{table=$entry.table;action='update';id=$previous.id;version=$previous._version;values=$fields} 409
 }
 Assert-Status @{table='machines';action='delete';id=$machine.row.id;version=$machine.row._version} 409
 $saved = Invoke-RestMethod "$base/dashboard.php" -WebSession $session
 if (($saved.data.production_records | Where-Object id -eq $production.row.id).notes -ne '中文更新已儲存') { throw 'UTF-8 roundtrip failed' }
 if (($saved.data.cnc_compensation_records | Where-Object id -eq $precision.row.id).forth_new_compensate_1 -ne '-0.0242') { throw 'Decimal roundtrip failed' }
 Write-Output 'PASS: six-table HTTP create/update/read; conflict, validation, CSRF and dependency checks.'
} finally {
 for ($i=$created.Count-1; $i -ge 0; $i--) {
  $entry=$created[$i]
  Send-Record @{table=$entry.table;action='delete';id=$entry.row.id;version=$entry.row._version} | Out-Null
  $entry.deleted=$true
 }
}
$final = Invoke-RestMethod "$base/dashboard.php" -WebSession $session
foreach ($table in $initial.data.PSObject.Properties.Name) {
 if (@($initial.data.$table).Count -ne @($final.data.$table).Count) { throw "Row count changed: $table" }
 foreach ($row in $initial.data.$table) {
  $match = $final.data.$table | Where-Object id -eq $row.id
  if ($match._version -ne $row._version) { throw "Existing record changed: $table #$($row.id)" }
 }
}
Write-Output 'PASS: test records deleted; all existing records unchanged.'
