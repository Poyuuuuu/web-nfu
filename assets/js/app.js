'use strict';
const esc = value => String(value ?? '—').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
let snapshot, loading = false, schema = {}, csrf = '', writeAllowed = false;
function tableRows(target, rows, fields, managedTable) {
 const body = document.querySelector(target);
 if (!body) return;
 const head = body.closest('table').querySelector('thead tr');
 if (managedTable && head && !head.querySelector('[data-actions]')) head.insertAdjacentHTML('beforeend','<th data-actions>操作</th>');
 body.innerHTML = rows.length ? rows.map(row => `<tr>${fields.map(field => `<td>${esc(row[field])}</td>`).join('')}${managedTable ? `<td>${rowActions(managedTable,row)}</td>` : ''}</tr>`).join('') : `<tr><td colspan="${fields.length+(managedTable ? 1 : 0)}">尚無資料</td></tr>`;
}
function notice(text, failed = false) {
 let node = document.getElementById('connection-notice');
 if (!node) { node = document.createElement('p'); node.id = 'connection-notice'; node.setAttribute('role','status'); document.querySelector('main').prepend(node); }
 node.textContent = text; node.style.color = failed ? '#ff7777' : '#7dd3a8';
}
async function refresh() {
 if (loading || document.querySelector('dialog[open]')) return; loading = true;
 try {
  if (location.protocol === 'file:') throw new Error('請從 http://localhost/web-nfu/ 開啟網站，不要直接雙擊 HTML。');
  const response = await fetch('api/dashboard.php', {cache:'no-store',signal:AbortSignal.timeout(10000)});
  const result = await response.json();
  if (!response.ok || !result.success) throw new Error(result.message || 'API 讀取失敗');
  // A dialog may have opened while this request was in flight.
  if (document.querySelector('dialog[open]')) return;
  schema=result.schema; csrf=result.csrf; writeAllowed=result.writeAllowed; snapshot=result.data;
  render(result.data); renderManagement();
  notice(`已連線：${result.database}｜更新時間 ${new Date(result.fetchedAt).toLocaleString('zh-TW')}｜每 15 秒更新`);
 } catch (error) {
  notice(`${snapshot ? '更新失敗，目前顯示上次成功讀取的資料。' : '尚未取得資料。'} ${error.message}`, true);
  const status = document.querySelector('.mqtt-status-text'); if (status) status.textContent = '資料庫連線失敗';
 } finally { loading = false; }
}
function render(data) {
 const page = document.body.dataset.page;
 if (page === 'machine-connect') {
  const rows = data.cnc_status_logs;
  tableRows('#connect-device-table', rows, ['id','pk_autonum','external_id','cnc_num','status','start_time','end_time','interval_minutes','operation_mode','message','cause','action_text'],'cnc_status_logs');
  document.querySelector('.mqtt-status-text').textContent = '資料庫已連線';
  const metrics = document.querySelectorAll('.mqtt-metric-value');
  metrics[0].textContent = new Set(rows.map(row => row.cnc_num)).size;
  metrics[1].textContent = rows.length; metrics[2].textContent = new Date().toLocaleTimeString('zh-TW');
  document.querySelector('.mqtt-machine-empty').textContent = '顯示資料庫已儲存的歷史狀態紀錄，不代表機台即時連線狀態。';
  distribution('machine-chart-1', rows, false); distribution('machine-chart-2', rows, true);
 }
 if (page === 'production-history') {
  window.renderProductionCharts(data);
  const rows = data.production_records.map(row => ({...row,
   machine_name:recordName(data.machines.find(item => item.id === row.machine_id),'machines'),
   process_name:recordName(data.processes.find(item => item.id === row.process_id),'processes'),
   model_name:recordName(data.machine_models.find(item => item.id === data.machines.find(m => m.id === row.machine_id)?.machine_model_id),'machine_models')
  }));
  tableRows('#production-detail-body', rows, ['id','machine_name','process_name','status','preparation_time','online_time','pause_time','resume_time','finish_time','working_hours','acceptance_time','picking_time','exception_time','skip','notes'],'production_records');
  document.getElementById('kanban-list').innerHTML = rows.map(row => `<div class="kanban-card"><div class="kanban-header"><strong>${esc(row.machine_name)} / ${esc(row.model_name)}</strong></div><p>製程：${esc(row.process_name)}</p><p>狀態：${esc(row.status)}</p><p>實際工時：${esc(row.working_hours)} 小時</p><p>${esc(row.notes)}</p></div>`).join('') || '尚無生產履歷';
 }
 if (page === 'precision-tracking') {
  const records = data.cnc_compensation_records;
  const groups = [...new Map(records.map(row => [JSON.stringify([row.cnc_name,row.alpha_one_id]),row])).values()];
  document.getElementById('selection-table-body').innerHTML = groups.map((row,i) => `<tr><td>${esc(row.cnc_name)}</td><td>${esc(row.alpha_one_id)}</td><td><button class="selection-action-btn view" data-group="${i}">查看</button></td></tr>`).join('') || '<tr><td colspan="3">尚無精度資料</td></tr>';
  document.querySelectorAll('[data-group]').forEach(button => button.onclick = () => {
   const row = groups[Number(button.dataset.group)];
   document.getElementById('precision-main-screen').dataset.selection = JSON.stringify([row.cnc_name,row.alpha_one_id]); showPrecision(records);
  });
  if (document.getElementById('precision-main-screen').dataset.selection) showPrecision(records);
 }
}
function distribution(id, rows, duration) {
 const original = document.getElementById(id), panel = original.closest('.chart-panel'), counts = Object.create(null);
 rows.forEach(row => { const key = row.status || 'Unknown'; counts[key] = (counts[key] || 0) + (duration ? Number(row.interval_minutes || 0) : 1); });
 const total = Object.values(counts).reduce((sum,value) => sum + value,0);
 const chart = document.createElement('div'); chart.id = id;
 chart.innerHTML = Object.entries(counts).map(([status,count]) => `<p>${esc(status)}：${count} ${duration ? '分鐘' : '筆'} (${total ? (count/total*100).toFixed(1) : 0}%)</p><div style="height:12px;background:#3d9bff;width:${total ? count/total*100 : 0}%"></div>`).join('') || '尚無資料';
 original.replaceWith(chart);
 panel.querySelector('.chart-title').textContent = duration ? '歷史狀態累計時間' : '歷史狀態筆數';
 panel.querySelector('.chart-legend').textContent = duration && !total ? '目前沒有可統計的時間' : '';
}
function showPrecision(records) {
 const screen = document.getElementById('precision-main-screen');
 const [machine,sensor] = JSON.parse(screen.dataset.selection);
 document.getElementById('precision-selection-screen').style.display = 'none'; screen.style.display = 'block';
 document.getElementById('selected-school-name').textContent = machine;
 document.getElementById('selected-sensor-id').textContent = sensor || '—';
 const selectedRows=records.filter(row=>row.cnc_name===machine && row.alpha_one_id===sensor)
  .sort((a,b)=>String(b.created_at||'').localeCompare(String(a.created_at||'')) || Number(b.id)-Number(a.id));
 document.getElementById('measurement-summary').textContent='依資料建立時間由新到舊排列，共 '+selectedRows.length+' 筆。';
 tableRows('#precision-table tbody',selectedRows,['id','cnc_name','controller','ip','cnc_type','rotary_axis','alpha_one_id','created_at','fulfill_time','forth_new_compensate_1','forth_new_compensate_2','fifth_new_compensate_1','fifth_new_compensate_2'],'cnc_compensation_records');
}
document.addEventListener('DOMContentLoaded', () => {
 document.querySelectorAll('[data-refresh]').forEach(button => button.onclick = refresh);
 const back = document.getElementById('back-to-selection');
 if (back) back.onclick = () => {
  const screen = document.getElementById('precision-main-screen'); delete screen.dataset.selection; screen.style.display = 'none';
  document.getElementById('precision-selection-screen').style.display = 'flex';
 };
 refresh(); setInterval(refresh,15000);
});
