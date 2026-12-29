'use strict';
const tableNames = {cnc_status_logs:'機台狀態',cnc_compensation_records:'精度紀錄',production_records:'生產履歷',machine_models:'機型',machines:'機號',processes:'製程'};
const fieldLabels = {cnc_name:'機台名稱',cnc_num:'機台編號',machine_model_id:'機型',machine_id:'機號',process_id:'製程',name:'名稱',standard_hours:'標準工時（小時）',working_hours:'實際工時（小時）',status:'狀態',skip:'是否跳過',pk_autonum:'原始 PK',external_id:'原始 ID',end_time:'結束時間（保留原始格式）',interval_minutes:'間隔（分鐘）',operation_mode:'操作模式',message:'訊息',cause:'原因',action_text:'動作內容',controller:'控制器',ip:'IP 位址',cnc_type:'CNC 類型',rotary_axis:'旋轉軸',alpha_one_id:'感測器序號',fulfill_time:'完成時間',forth_new_compensate_1:'第四軸補正值 1',forth_new_compensate_2:'第四軸補正值 2',fifth_new_compensate_1:'第五軸補正值 1',fifth_new_compensate_2:'第五軸補正值 2'};
const parentTables = {machine_model_id:'machine_models',machine_id:'machines',process_id:'processes'};
function recordName(row,table) {
 if (!row) return '—';
 const name=String(row.name ?? '').trim();
 return !name || /^[?？\s]+$/.test(name) ? `未命名${tableNames[table]} #${row.id}` : table==='processes' ? `${row.name} #${row.id}` : row.name;
}
function rowActions(table,row) {
 return writeAllowed ? `<button class="action-btn edit" data-edit="${table}" data-id="${row.id}">修改</button> <button class="action-btn delete" data-delete="${table}" data-id="${row.id}">刪除</button>` : '僅供檢視';
}
function renderManagement() {
 let tools=document.getElementById('management-tools');
 if (!tools) {
  tools=document.createElement('section'); tools.id='management-tools'; tools.className='management-tools';
  document.getElementById('connection-notice')?.after(tools);
  if (!tools.isConnected) document.querySelector('main').prepend(tools);
 }
 const current={ 'machine-connect':'cnc_status_logs','production-history':'production_records','precision-tracking':'cnc_compensation_records'}[document.body.dataset.page];
 tools.innerHTML=writeAllowed ? `<button class="primary-btn" data-create="${current}">新增${tableNames[current]}</button><span>儲存後會寫入資料庫；編輯期間暫停自動更新。</span>` : '管理功能僅限在伺服器本機操作。';
 if (document.body.dataset.page!=='production-history') return;
 let master=document.getElementById('master-data');
 if (!master) { master=document.createElement('section'); master.id='master-data'; master.className='card'; document.querySelector('main').append(master); }
 const expanded=new Set([...master.querySelectorAll('details[open]')].map(node=>node.dataset.table));
 master.innerHTML='<h2>基本資料管理</h2><p>先建立機型、機號與製程，再新增生產履歷。</p>'+['machine_models','machines','processes'].map(table => {
  const fields=['id',...Object.keys(schema[table])];
  return `<details data-table="${table}"${expanded.has(table) ? ' open' : ''}><summary>${tableNames[table]}（${snapshot[table].length} 筆）</summary>${writeAllowed ? `<button class="primary-btn" data-create="${table}">新增${tableNames[table]}</button>` : ''}<div class="table-scroll"><table class="data-table"><thead><tr>${fields.map(field=>`<th>${esc(fieldLabels[field] || field)}</th>`).join('')}<th>操作</th></tr></thead><tbody>${snapshot[table].map(row=>`<tr>${fields.map(field=>`<td>${esc(parentTables[field] ? recordName(snapshot[parentTables[field]].find(parent=>parent.id===row[field]),parentTables[field]) : field === 'name' ? recordName(row,table) : row[field])}</td>`).join('')}<td>${rowActions(table,row)}</td></tr>`).join('') || `<tr><td colspan="${fields.length+1}">尚無資料</td></tr>`}</tbody></table></div></details>`;
 }).join('');
}
function fieldControl(field,rule,row) {
 let value=row ? row[field] : rule.default;
 if (!row && document.body.dataset.page==='precision-tracking') {
  const selection=document.getElementById('precision-main-screen').dataset.selection;
  if (selection) { const [machine,sensor]=JSON.parse(selection); if (field==='cnc_name') value=machine; if (field==='alpha_one_id') value=sensor; }
 }
 const label=fieldLabels[field] || rule.label;
 const required=rule.nullable ? '' : ' required';
 const common=`name="${field}" id="field-${field}"${required}`;
 let control;
 let options;
 if (parentTables[field]) options=snapshot[parentTables[field]].map(item=>[String(item.id),recordName(item,parentTables[field])]);
 else if (rule.type.startsWith('enum(')) options=[...rule.type.matchAll(/'([^']*)'/g)].map(match=>[match[1],match[1]]);
 else if (field==='skip') options=[['0','否'],['1','是']];
 if (options) {
  control=`<select ${common}><option value="">請選擇</option>${options.map(([key,text])=>`<option value="${esc(key)}"${String(value)===key ? ' selected' : ''}>${esc(text)}</option>`).join('')}</select>`;
 } else if (rule.type==='text') control=`<textarea ${common} rows="3">${esc(value ?? '')}</textarea>`;
 else {
  let type='text', extra='';
  if (rule.type==='datetime') { type='datetime-local'; extra=' step="1" min="1000-01-01T00:00" max="9999-12-31T23:59:59"'; value=value?.replace(' ','T'); }
  else if (/^(int|tinyint)/.test(rule.type)) { type='number'; extra=' step="1" min="-2147483648" max="2147483647"'; }
  else if (rule.type.startsWith('decimal')) {
   // Text input preserves the exact decimal representation, including trailing zeros.
   extra=' inputmode="decimal"';
  } else { const length=rule.type.match(/^varchar\((\d+)\)/); if (length) extra=` maxlength="${length[1]}"`; }
  control=`<input ${common} type="${type}" value="${esc(value ?? '')}"${extra}>`;
 }
 return `<label for="field-${field}">${esc(label)}${rule.nullable ? '（選填）' : ' *'}${control}</label>`;
}
function openEditor(table,id,remove=false) {
 if (!snapshot || !writeAllowed || document.querySelector('dialog[open]')) return;
 const row=id ? snapshot[table].find(item=>String(item.id)===String(id)) : null;
 if (id && !row) { notice('資料已不存在，請重新讀取。',true); return; }
 const dialog=document.createElement('dialog'); dialog.className='record-dialog';
 const title=`${remove ? '刪除' : row ? '修改' : '新增'}${tableNames[table]}${row ? ` #${row.id}` : ''}`;
 dialog.innerHTML=`<form><h2>${esc(title)}</h2>${remove ? `<p>確定刪除這筆紀錄？此操作會永久刪除資料庫中的資料。</p><p>${esc(row.name || row.cnc_name || row.cnc_num || `生產履歷 #${row.id}`)}</p>` : `<div class="record-form-grid">${Object.entries(schema[table]).map(([field,rule])=>fieldControl(field,rule,row)).join('')}</div>`}<p class="record-error" role="alert"></p><div class="record-dialog-actions"><button type="button" data-cancel class="ghost-btn">取消</button><button type="submit" class="primary-btn">${remove ? '確認刪除' : '儲存'}</button></div></form>`;
 document.body.append(dialog); dialog.showModal();
 let busy=false;
 const close=()=>{ if (!busy) { dialog.close(); dialog.remove(); } };
 dialog.querySelector('[data-cancel]').onclick=close;
 dialog.addEventListener('cancel',event=>{event.preventDefault();close();});
 dialog.querySelector('form').onsubmit=async event=>{
  event.preventDefault(); if (busy) return;
  const payload={table,action:remove ? 'delete' : row ? 'update' : 'create',id:row?.id,version:row?._version};
  if (!remove) payload.values=Object.fromEntries(new FormData(event.target));
  const errorNode=dialog.querySelector('.record-error'); errorNode.textContent='';
  busy=true;
  const buttons=dialog.querySelectorAll('button'); buttons.forEach(button=>button.disabled=true);
  let received=false;
  try {
   const response=await fetch('api/records.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(payload),signal:AbortSignal.timeout(15000)});
   const result=await response.json(); received=true;
   if (!response.ok || !result.success) throw new Error(result.message || '儲存失敗');
   if (table==='cnc_compensation_records' && !remove) document.getElementById('precision-main-screen').dataset.selection=JSON.stringify([result.record.cnc_name,result.record.alpha_one_id]);
   busy=false; close(); await refresh();
   let flash=document.getElementById('write-result');
   if (!flash) { flash=document.createElement('p'); flash.id='write-result'; flash.setAttribute('role','status'); document.querySelector('main').prepend(flash); }
   flash.textContent=remove ? `已刪除${tableNames[table]} #${row.id}` : `已儲存${tableNames[table]} #${result.record.id}`;
  } catch(error) {
   busy=false; buttons.forEach(button=>button.disabled=false);
   errorNode.textContent=received ? error.message : '未能確認儲存結果。請關閉視窗並重新讀取資料後確認，避免重複新增。';
   if (!received) dialog.querySelector('[type="submit"]').disabled=true;
  }
 };
}
document.addEventListener('click',event=>{
 const button=event.target.closest('[data-create],[data-edit],[data-delete]');
 if (!button) return;
 const table=button.dataset.create || button.dataset.edit || button.dataset.delete;
 if (!Object.hasOwnProperty.call(tableNames,table)) return;
 openEditor(table,button.dataset.id,Boolean(button.dataset.delete));
});

