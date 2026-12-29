const {productionGroups}=require('../assets/js/analytics.js');
const assert=require('node:assert/strict');
const records=[[1,1,'0.10',0],[1,1,'0.20','0'],[1,2,'4.00',1],[2,1,240,2],[3,1,null,0],[4,1,0,0]];
const groups=productionGroups({machines:[],processes:[],production_records:records.map(([machine_id,process_id,working_hours,skip],id)=>({machine_id,process_id,working_hours,skip,id}))});
assert.deepEqual(groups.map(g=>[g.raw,g.included,g.pending,g.skipped]),[[4.3,0.3,0,1],[240,null,1,0],[null,null,1,0],[0,0,0,0]]);
assert.equal(groups[0].processes.length,2);
assert.equal(groups[0].processes[0].included,0.3);
