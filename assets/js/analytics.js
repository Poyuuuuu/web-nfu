'use strict';
const Viz = (() => {
 const escape = value => String(value ?? '—').replace(/[&<>"']/g, char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
 const number = value => value===null || value===undefined || String(value).trim()==='' || !Number.isFinite(Number(value)) ? null : Number(value);
 const numeric = (value, digits=0) => new Intl.NumberFormat('zh-TW',{maximumFractionDigits:digits}).format(value);
 const colors = ['#51b8ff','#ff8291','#a89cff','#f7bf63','#57d4b1','#d699d2'];
 const statusColor = status => ({Idle:'#51b8ff',Offline:'#8b95a5',Alarm:'#ff454f',Hold:'#ffd04d',Running:'#57d4b1',Warning:'#f7bf63',Error:'#ff5b71','已完成':'#57d4b1','已上線':'#51b8ff','未開始':'#a89cff','異常':'#ff8291','暫停中':'#f7bf63','備料中':'#71d0da','已跳過':'#a2aebb'}[status] || '#9bacc1');
 const fields = ['forth_new_compensate_1','forth_new_compensate_2','fifth_new_compensate_1','fifth_new_compensate_2'];
 function displayName(row,kind) {
  const name=String(row.name ?? '').trim();
  return !name || /^[?？\s]+$/.test(name) ? `未命名${kind} #${row.id}` : row.name;
 }
 function timestamp(value) {
  if (typeof value!=='string' || !/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value)) return null;
  const time=Date.parse(value.replace(' ','T')+'Z');
  return Number.isFinite(time) && new Date(time).toISOString().slice(0,19).replace('T',' ')===value ? time : null;
 }
 function groupCount(rows,key) {
  const result=new Map();
  for (const row of rows) { const label=String(row[key] ?? '未填寫'); result.set(label,(result.get(label) || 0)+1); }
  return [...result].map(([label,value])=>({label,value})).sort((a,b)=>b.value-a.value);
 }
 function intervalGroups(rows) {
  const groups=new Map(); let excluded=0;
  for (const row of rows) {
   const label=String(row.cnc_num ?? '未填寫');
   if (!groups.has(label)) groups.set(label,{label,value:0,segments:new Map()});
   const value=number(row.interval_minutes);
   if (value===null || value<0) { excluded++; continue; }
   const group=groups.get(label), status=String(row.status ?? '未填寫');
   group.value+=value; group.segments.set(status,(group.segments.get(status) || 0)+value);
  }
  return {groups:[...groups.values()].sort((a,b)=>b.value-a.value),excluded};
 }
 function modelGroups(data) {
  const counts=new Map(data.machine_models.map(row=>[String(row.id),{label:displayName(row,'機型'),value:0}]));
  for (const row of data.machines) {
   const key=String(row.machine_model_id);
   if (!counts.has(key)) counts.set(key,{label:`未對應機型 #${key}`,value:0});
   counts.get(key).value++;
  }
  return [...counts.values()].sort((a,b)=>b.value-a.value);
 }
 function workingGroups(data) {
  const result=new Map(); let missing=0;
  for (const row of data.production_records) {
   const value=number(row.working_hours);
   if (value===null || value<0) { missing++; continue; }
   const machine=data.machines.find(item=>String(item.id)===String(row.machine_id));
   const key=String(row.machine_id), label=machine?.name || `未對應機號 #${key}`;
   if (!result.has(key)) result.set(key,{label,value:0});
   result.get(key).value+=value;
  }
  return {groups:[...result.values()].sort((a,b)=>b.value-a.value),missing};
 }
 function statusWindow(rows,from='',to='') {
  const lo=from ? timestamp(from+' 00:00:00') : -Infinity;
  const hi=to ? timestamp(to+' 00:00:00')+86400000 : Infinity;
  return rows.flatMap(row=>{
   const start=timestamp(row.start_time), minutes=number(row.interval_minutes);
   if (start===null) return from||to ? [] : [row];
   if (minutes===null||minutes<=0) return start>=lo&&start<hi ? [row] : [];
   const overlap=Math.min(start+minutes*60000,hi)-Math.max(start,lo);
   return overlap>0 ? [{...row,interval_minutes:overlap/60000}] : [];
  });
 }
 function productionGroups(data) {
  const groups=new Map();
  for(const row of data.production_records){
   const key=String(row.machine_id);
   if(!groups.has(key))groups.set(key,{label:data.machines.find(m=>String(m.id)===key)?.name||`未對應機號 #${key}`,rows:[]});
   const process=data.processes.find(p=>String(p.id)===String(row.process_id));
   groups.get(key).rows.push({...row,process_label:process ? displayName(process,'製程')+` #${process.id}` : `未對應製程 #${row.process_id}`});
  }
  return [...groups.entries()].map(([id,g])=>{
   const processes=new Map();
   for(const row of g.rows){
    const processId=String(row.process_id);
    if(!processes.has(processId)) processes.set(processId,{label:row.process_label,rows:[]});
    processes.get(processId).rows.push(row);
   }
   return {...g,id,...hourTotals(g.rows),processes:[...processes.values()].map(p=>({...p,...hourTotals(p.rows)}))};
  });
 }
 function hourTotals(rows) {
  let raw=0, included=0, pending=0, skipped=0, valid=0, counted=0;
  for(const row of rows){
   const hours=number(row.working_hours);
   const units=hours===null ? null : Math.round(hours*100);
   if(units!==null){raw+=units;valid++;}
   if(String(row.skip)==='1'||row.status==='已跳過'){skipped++;continue;}
   if(units===null||units<0||String(row.skip)!=='0'){pending++;continue;}
   included+=units;counted++;
  }
  return {raw:valid?raw/100:null,included:counted?included/100:null,pending,skipped,counted};
 }
 function precisionKey(row) { return JSON.stringify([row.cnc_name,row.alpha_one_id,row.rotary_axis]); }
 function axisNames(axis) {
  return axis==='A_C' ? ['YOA','ZOA','XOC','YOC'] : axis==='B_C' ? ['XOB','ZOB','XOC','YOC'] : ['第四軸補正 1','第四軸補正 2','第五軸補正 1','第五軸補正 2'];
 }
 function points(rows,field) {
  return rows.map(row=>({time:timestamp(row.created_at),value:number(row[field]),label:row.created_at,id:row.id})).filter(row=>row.time!==null).sort((a,b)=>a.time-b.time || Number(a.id)-Number(b.id));
 }
 return {statusWindow,productionGroups,escape,number,numeric,colors,statusColor,fields,displayName,timestamp,groupCount,intervalGroups,modelGroups,workingGroups,precisionKey,axisNames,points};
})();
if (typeof module!=='undefined') module.exports=Viz;

if (typeof document!=='undefined') {
 const $=id=>document.getElementById(id), e=Viz.escape;
 let data, capturedAt='', busy=false;
 const empty=(title,body='')=>`<div class="empty-chart"><strong>${e(title)}</strong><span>${e(body)}</span></div>`;
 function donut(target,groups) {
  const total=groups.reduce((sum,row)=>sum+row.value,0);
  if (!total) { $(target).innerHTML=empty('尚無可統計的紀錄'); return; }
  let offset=0;
  const circles=groups.map(row=>{
   const percent=row.value/total*100;
   const svg=`<circle cx="100" cy="100" r="70" pathLength="100" fill="none" stroke="${Viz.statusColor(row.label)}" stroke-width="22" stroke-dasharray="${percent} ${100-percent}" stroke-dashoffset="${-offset}" transform="rotate(-90 100 100)"><title>${e(row.label)}：${row.value} 筆</title></circle>`;
   offset+=percent; return svg;
  }).join('');
  $(target).innerHTML=`<div class="donut-layout"><svg viewBox="0 0 200 200" role="img" aria-label="${e(groups.map(row=>`${row.label} ${row.value} 筆`).join('，'))}">${circles}<text x="100" y="99" text-anchor="middle" fill="#edf4fb" font-size="34" font-weight="700">${total}</text><text x="100" y="123" text-anchor="middle" fill="#a7b8c9" font-size="12">歷史紀錄</text></svg><ul class="chart-legend-list">${groups.map(row=>`<li><i class="viz-dot" style="background:${Viz.statusColor(row.label)}"></i>${e(row.label)}<strong>${row.value} 筆 · ${(row.value/total*100).toFixed(1)}%</strong></li>`).join('')}</ul></div>`;
 }
 function bars(target,groups,unit='',stacked=false) {
  if (!groups.length) { $(target).innerHTML=empty('尚無可統計的資料'); return; }
  const max=Math.max(...groups.map(row=>row.value),0), legend=new Map();
  $(target).innerHTML=groups.map((row,index)=>{
   const segments=stacked ? [...row.segments] : [[row.label,row.value]];
   const chunks=segments.map(([label,value])=>{
    const color=stacked ? Viz.statusColor(label) : Viz.colors[index%Viz.colors.length];
    if (stacked) legend.set(label,color);
    return `<span class="bar-segment" style="width:${max ? value/max*100 : 0}%;background:${color}" title="${e(label)}：${Viz.numeric(value,2)} ${e(unit)}"></span>`;
   }).join('');
   return `<div class="bar-row"><div class="bar-caption"><span>${e(row.label)}</span><strong>${Viz.numeric(row.value,2)} ${e(unit)}</strong></div><div class="bar-track" role="img" aria-label="${e(row.label)}：${Viz.numeric(row.value,2)} ${e(unit)}">${chunks}</div></div>`;
  }).join('')+(stacked ? `<div class="mini-legend">${[...legend].map(([label,color])=>`<span><i class="viz-dot" style="background:${color}"></i>${e(label)}</span>`).join('')}</div>` : '');
 }
 function setOptions(target,options,includeAll=false) {
  const select=$(target), previous=select.value;
  select.innerHTML=(includeAll ? '<option value="">全部機台</option>' : '')+options.map(([value,label])=>`<option value="${e(value)}">${e(label)}</option>`).join('');
  if ([...select.options].some(item=>item.value===previous)) select.value=previous;
 }
 function renderStatus() {
  const filter=$('status-machine').value,mode=$('status-mode').value;
  const from=mode==='daily' ? $('status-day').value : $('status-from').value;
  const to=mode==='daily' ? $('status-day').value : $('status-to').value;
  $('single-day-control').hidden=mode!=='daily';
  $('range-controls').hidden=mode==='daily';
  if((from&&Viz.timestamp(from+' 00:00:00')===null)||(to&&Viz.timestamp(to+' 00:00:00')===null)||(from&&to&&from>to)|| (mode==='daily'&&!from)){
   $('status-note').textContent='請選擇有效日期，起日不可晚於迄日。';$('machine-bars').innerHTML=empty('日期範圍無效');return;
  }
  const rows=Viz.statusWindow(data.cnc_status_logs.filter(row=>!filter||row.cnc_num===filter),from,to);
  const summary=Viz.intervalGroups(rows);
  $('status-note').textContent=`${rows.length} 筆符合條件的紀錄。${from||to ? `${from||'最早'} 至 ${to||'最新'}` : '全部日期'}。跨日紀錄按起始時間與 interval_minutes 截取所選區間。`;
  $('interval-title').textContent=mode==='rate'?'各機台稼動率（紀錄時間占比）':mode==='daily'?'單日各機台狀態時間':'各機台狀態累計時間';
  $('interval-note').textContent=mode==='rate'?'Running 分鐘 ÷ 已記錄總分鐘 × 100%。未記錄時段不納入分母，重疊紀錄會重複計入，不等同排班稼動率。':'單位：分鐘。Alarm 紅色、Hold 黃色、Offline 灰色。';
  if(summary.excluded)$('interval-note').textContent+=` ${summary.excluded} 筆無效時間未納入。`;
  if(mode==='rate'){
   $('machine-bars').innerHTML=summary.groups.map(g=>{const rate=g.value>0?(g.segments.get('Running')||0)/g.value*100:null;return `<div class="bar-row"><div class="bar-caption"><span>${e(g.label)}</span><strong>${rate===null?'無有效時間':rate.toFixed(1)+'%'}</strong></div><div class="bar-track"><span class="bar-segment" style="width:${rate||0}%;background:#57d4b1"></span></div></div>`;}).join('')||empty('尚無符合日期的資料');
  }else bars('machine-bars',summary.groups,'分鐘',true);
 }
 function renderProduction() {
  bars('model-bars',Viz.modelGroups(data),'台');
  bars('production-status',Viz.groupCount(data.production_records,'status'),'筆');
  const standards=data.processes.filter(row=>Viz.number(row.standard_hours)!==null && Viz.number(row.standard_hours)>=0).map(row=>({label:Viz.displayName(row,'製程'),value:Viz.number(row.standard_hours)}));
  bars('standard-bars',standards,'小時');
  if (standards.length && standards.every(row=>row.value===0)) $('standard-bars').insertAdjacentHTML('beforeend','<p class="chart-subtitle">來源中的標準工時全部為 0，尚無可比較的工時差異。</p>');
  renderMachineHours(Viz.productionGroups(data));
 }
 function renderMachineHours(groups) {
  const host=$('working-bars');
  const fingerprint=JSON.stringify(groups);
  if(host._hoursData===fingerprint)return;
  host._hoursData=fingerprint;
  if(!host.querySelector('select')){
   host.innerHTML=`<div class="status-filters"><label>機號 <select id="hours-machine"></select></label>
    <label>顯示 <select id="hours-filter"><option value="all">全部履歷</option><option value="positive">原始小計大於零</option><option value="pending">有待核對紀錄</option></select></label></div>
    <p id="hours-count" class="muted" aria-live="polite"></p><div id="hours-list"></div>`;
  }
  const select=$('hours-machine'), filter=$('hours-filter'), list=$('hours-list');
  const prior=select.value;
  const options='<option value="">全部機號</option>'+[...groups].sort((a,b)=>a.label.localeCompare(b.label,'zh-Hant',{numeric:true})).map(g=>`<option value="${e(g.id)}">${e(g.label)} (#${e(g.id)})</option>`).join('');
  if(select.dataset.options!==options){select.innerHTML=options;select.dataset.options=options;select.value=groups.some(g=>g.id===prior)?prior:'';}
  const hours=n=>n===null?'—':n.toLocaleString('zh-TW',{minimumFractionDigits:2,maximumFractionDigits:2});
  function draw(reset=false){
   const visible=groups.filter(g=>(!select.value||select.value===g.id)&&(filter.value==='all'||(filter.value==='positive'?g.raw>0:g.pending>0)))
    .sort((a,b)=>(b.raw??-Infinity)-(a.raw??-Infinity)||a.label.localeCompare(b.label,'zh-Hant',{numeric:true}));
   const sum=key=>visible.reduce((n,g)=>n+g[key],0);
   $('hours-count').textContent=`${visible.length} 個機號 · ${visible.reduce((n,g)=>n+g.rows.length,0)} 筆履歷 · 計入 ${sum('counted')} 筆 · 跳過 ${sum('skipped')} 筆 · 待核對 ${sum('pending')} 筆`;
   const opened=new Set([...list.querySelectorAll('details[open]')].map(d=>d.dataset.id));
   const max=Math.max(0,...visible.map(g=>g.raw||0));
   const html=visible.map(g=>`<details data-id="${e(g.id)}" ${(reset?select.value===g.id:opened.has(g.id))?'open':''}>
    <summary><strong>${e(g.label)}</strong><span>${g.processes.length} 製程 · ${g.rows.length} 筆</span>
    <span>原始小計 <b>${hours(g.raw)}</b> 小時</span><span>計入工時 <b>${hours(g.included)}</b> 小時</span>
    <span class="${g.pending?'needs-review':''}">待核對 ${g.pending} 筆</span>
    <span class="hour-track" aria-hidden="true"><i style="width:${max?Math.max(0,g.raw||0)/max*100:0}%"></i></span></summary>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>製程／履歷 ID</th><th>狀態</th><th>原始工時（小時）</th><th>計入工時（小時）</th></tr></thead><tbody>
    ${g.processes.map(p=>`<tr class="hour-process"><th scope="row">${e(p.label)}</th><td>${p.rows.length} 筆</td><td>${hours(p.raw)}</td><td>${hours(p.included)}</td></tr>
    ${p.rows.map(r=>`<tr><td>履歷 #${e(r.id)}</td><td>${e(r.status)}</td><td>${hours(Viz.number(r.working_hours))}</td><td>${String(r.skip)==='1'||r.status==='已跳過'?'已跳過':String(r.skip)!=='0'?'待核對（跳過值 '+e(r.skip)+'）':Viz.number(r.working_hours)===null||Number(r.working_hours)<0?'待核對':hours(Number(r.working_hours))}</td></tr>`).join('')}`).join('')}
    </tbody></table></div></details>`).join('')||empty('沒有符合條件的機號');
   if(reset||list.innerHTML!==html){const top=list.scrollTop;list.innerHTML=html;list.scrollTop=reset?0:top;}
  }
  select.onchange=filter.onchange=()=>draw(true);
  draw();
 }
 function lineCard(rows,field,label,index) {
  const series=Viz.points(rows,field), valid=series.filter(point=>point.value!==null);
  const axisLabel=`${label} · ${index<2 ? '第四軸' : '第五軸'}補正 ${index%2+1}`;
  if (!valid.length) return `<article class="viz-card"><h3>${e(axisLabel)}</h3>${empty('尚無有效數值或時間')}</article>`;
  const last=valid[valid.length-1], first=valid[0];
  let min=Math.min(...valid.map(point=>point.value)), max=Math.max(...valid.map(point=>point.value));
  const padding=Math.max((max-min)*.15,.0001); min-=padding; max+=padding;
  const tMin=valid[0].time,tMax=valid[valid.length-1].time;
  const x=time=>tMax===tMin ? 263 : 86+(time-tMin)/(tMax-tMin)*354;
  const y=value=>166-(value-min)/(max-min)*138;
  let connected=false;
  const path=series.map(point=>{
   if (point.value===null) { connected=false; return ''; }
   const command=connected ? 'L' : 'M'; connected=true;
   return `${command}${x(point.time).toFixed(2)},${y(point.value).toFixed(2)}`;
  }).join(' ');
  const ticks=[max,(min+max)/2,min];
  const grid=ticks.map(value=>`<line x1="86" y1="${y(value)}" x2="440" y2="${y(value)}" stroke="#294157"/><text x="77" y="${y(value)+4}" text-anchor="end">${value.toFixed(4)}</text>`).join('');
  const dots=valid.map(point=>`<circle class="plot-point" tabindex="0" cx="${x(point.time)}" cy="${y(point.value)}" r="4.5" fill="${Viz.colors[index]}" data-tip="#${e(point.id)} · ${e(point.label)} · ${e(label)} = ${point.value.toFixed(4)}" aria-label="${e(point.label)} ${e(label)} ${point.value.toFixed(4)}"><title>${e(point.label)}：${point.value.toFixed(4)}</title></circle>`).join('');
  const timeLabel=point=>`${point.label.slice(0,10)} ${point.label.slice(11,19)}`;
  const times=tMin===tMax ? `<text x="263" y="191" text-anchor="middle">${timeLabel(first)}</text>` : `<text x="86" y="191">${timeLabel(first)}</text><text x="440" y="191" text-anchor="end">${timeLabel(last)}</text>`;
  const delta=last.value-first.value;
  return `<article class="viz-card"><h3>${e(axisLabel)}</h3><p class="chart-subtitle">${valid.length} 筆有效量測 · 各圖採獨立 Y 軸刻度</p><div class="trend-summary"><strong>${last.value.toFixed(4)}</strong><span>${valid.length>1 ? `相對首筆 ${delta>=0 ? '+' : ''}${delta.toFixed(4)}` : '僅一筆，尚無趨勢'}</span></div><svg class="trend-chart" viewBox="0 0 460 210" role="img" aria-label="${e(axisLabel)}時間趨勢">${grid}<path d="${path}" fill="none" stroke="${Viz.colors[index]}" stroke-width="2.5"/>${dots}${times}</svg><p class="trend-tip" aria-live="polite">${e(last.label)} 最新值；滑鼠移至點位或使用 Tab 查看數值。</p></article>`;
 }
 function renderPrecision() {
  const selected=$('precision-machine').value;
  const rows=data.cnc_compensation_records.filter(row=>Viz.precisionKey(row)===selected);
  if (!rows.length) { $('precision-charts').innerHTML=empty('尚無精度紀錄'); $('precision-note').textContent=''; $('precision-head').innerHTML=''; $('precision-rows').innerHTML=''; return; }
  const labels=Viz.axisNames(rows[0].rotary_axis);
  const dated=rows.map(row=>row.created_at).filter(time=>Viz.timestamp(time)!==null).sort();
  const distinct=new Set(dated).size;
  $('precision-note').textContent='依資料建立時間排列，共 '+rows.length+' 筆。'+(dated.length?dated[0]+' 至 '+dated.at(-1)+'。':'')+(distinct<dated.length?'同一秒建立的紀錄可能重疊，請展開原始數值查看各筆 ID。':'');
  $('precision-charts').innerHTML=dated.length ? Viz.fields.map((field,index)=>lineCard(rows,field,labels[index],index)).join('') : empty('尚無有效的資料建立時間');
  $('precision-charts').querySelectorAll('[data-tip]').forEach(point=>{
   const show=()=>point.closest('article').querySelector('.trend-tip').textContent=point.dataset.tip;
   point.addEventListener('mouseenter',show); point.addEventListener('focus',show); point.addEventListener('click',show);
  });
  $('precision-head').innerHTML=`<tr><th>ID</th><th>資料建立時間</th>${labels.map(label=>`<th>${e(label)}</th>`).join('')}</tr>`;
  $('precision-rows').innerHTML=[...rows].sort((a,b)=>String(a.created_at || '9999').localeCompare(String(b.created_at || '9999')) || Number(a.id)-Number(b.id)).map(row=>`<tr><td>${e(row.id)}</td><td>${e(row.created_at)}</td>${Viz.fields.map(field=>`<td>${Viz.number(row[field])===null ? '—' : Viz.number(row[field]).toFixed(4)}</td>`).join('')}</tr>`).join('');
 }
 function renderAll() {
  const statusMachines=[...new Set(data.cnc_status_logs.map(row=>row.cnc_num))].sort();
  const precisionGroups=[...new Map(data.cnc_compensation_records.map(row=>[Viz.precisionKey(row),row])).entries()].sort((a,b)=>String(a[1].cnc_name).localeCompare(String(b[1].cnc_name)));
  const previous=$('precision-machine').value;
  setOptions('status-machine',statusMachines.map(name=>[name,name]),true);
  setOptions('precision-machine',precisionGroups.map(([key,row])=>[key,`${row.cnc_name} / ${row.alpha_one_id || '未填序號'} / ${row.rotary_axis || '未填軸向'}`]));
  if (!previous || !precisionGroups.some(([key])=>key===previous)) {
   const most=precisionGroups.map(([key])=>({key,count:data.cnc_compensation_records.filter(row=>Viz.precisionKey(row)===key).length})).sort((a,b)=>b.count-a.count)[0];
   if (most) $('precision-machine').value=most.key;
  }
  $('viz-kpis').innerHTML=[['機聯網紀錄',data.cnc_status_logs.length,`${statusMachines.length} 台設備`],['精度量測',data.cnc_compensation_records.length,`${precisionGroups.length} 組機台／感測器`],['已建機號',data.machines.length,`${data.machine_models.length} 種機型`],['生產履歷',data.production_records.length,'依資料庫實際紀錄']].map(([label,value,note])=>`<div class="viz-kpi"><span>${label}</span><strong>${value}</strong><small>${note}</small></div>`).join('');
  if (!$('status-day').value) $('status-day').value=data.cnc_status_logs.map(r=>r.start_time).filter(v=>Viz.timestamp(v)!==null).sort().at(-1)?.slice(0,10)||new Date().toISOString().slice(0,10);
  renderStatus(); renderProduction(); renderPrecision();
 }
 async function loadData() {
  if (busy) return; busy=true;
  $('reload-data').disabled=true;
  $('source-status').textContent='正在讀取資料…';
  try {
   const response=await fetch('api/dashboard.php',{cache:'no-store',signal:AbortSignal.timeout(10000)});
   const result=await response.json();
   if (!response.ok || result.success===false) throw new Error(result.message || '資料讀取失敗');
   data=result.data; capturedAt=result.fetchedAt;
   renderAll(); $('analytics-content').hidden=false;
   $('source-status').textContent=`已連線 ${result.database}，${new Date(capturedAt).toLocaleString('zh-TW')} 更新；每 15 秒自動讀取資料庫。`;
   $('source-status').style.color='';
  } catch(error) {
   $('analytics-content').hidden=true;
   $('source-status').textContent=`無法讀取資料庫：${error.message}。請確認 Apache／MySQL 已啟動後重試。`;
   $('source-status').style.color='#ff9292';
  } finally { busy=false; $('reload-data').disabled=false; }
 }
 window.renderProductionCharts = function(databaseData) {
  data=databaseData;
  renderProduction();
 };
 document.addEventListener('DOMContentLoaded',()=>{
  if (!$('analytics-content')) return;
  $('reload-data').addEventListener('click',loadData);
  $('status-machine').addEventListener('change',renderStatus);
  $('precision-machine').addEventListener('change',renderPrecision);
  for(const id of ['status-mode','status-from','status-to','status-day']) $(id).addEventListener('change',renderStatus);
  loadData(); setInterval(loadData,15000);
 });
}

