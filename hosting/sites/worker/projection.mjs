export function projectTree(snapshot,selfId){
 const people=new Map(snapshot.people.map(p=>[p.id,{id:p.id,first_name:'',last_name:'',maiden_name:'',hebrew_name:'',birth_date:'',death_date:'',birth_place:'',notes:'',deceased:false,revision:'',version:1,can_edit:false,source_ids:[],review_count:0,field_claims:{}}]));
 const attrs=new Map(),relations=new Map();
 const fields={given_names:'first_name',family_name:'last_name',birth_surname:'maiden_name',birth_date:'birth_date',death_date:'death_date',birth_place:'birth_place',notes:'notes'};
 for(const c of snapshot.claims){
  const p=people.get(c.subject_person_id);if(!p)continue;
  if(c.created_at>p.revision)p.revision=c.created_at;
  if(!p.source_ids.includes(c.primary_source_id))p.source_ids.push(c.primary_source_id);
  if(!['confirmed','rejected'].includes(c.status))p.review_count++;
  if(c.status==='rejected')continue;
  if(c.claim_kind==='attribute'){
   const key=p.id+':'+c.predicate;if(!attrs.has(key))attrs.set(key,[]);attrs.get(key).push(c);
  }else if(c.predicate==='parent_of'&&c.status!=='disputed'&&people.has(c.related_person_id)){
   const key=p.id+':'+c.related_person_id;
   if(!relations.has(key))relations.set(key,{id:c.id,from_id:p.id,to_id:c.related_person_id,kind:'parent',claim_ids:[],status:'proposed'});
   const r=relations.get(key);r.claim_ids.push(c.id);if(c.status==='confirmed')r.status='confirmed';
  }
 }
 for(const claims of attrs.values()){
  claims.sort((a,b)=>Number(b.status==='confirmed')-Number(a.status==='confirmed')||(a.status==='confirmed'?b.created_at.localeCompare(a.created_at):a.created_at.localeCompare(b.created_at))||a.id.localeCompare(b.id));
  const first=claims[0],p=people.get(first.subject_person_id),values=[...new Set(claims.map(c=>c.value_text))];
  p.field_claims[first.predicate]={claim_ids:claims.map(c=>c.id),values,conflicting:values.length>1};
  const chosen=claims.find(c=>c.status!=='disputed');if(!chosen)continue;
  if(fields[chosen.predicate])p[fields[chosen.predicate]]=chosen.value_text||'';
  if(chosen.predicate==='display_name')p.display_name=chosen.value_text;
  if(chosen.predicate==='deceased')p.deceased=chosen.value_text==='true';
 }
 for(const p of people.values())p.display_name||=(`${p.first_name} ${p.last_name}`.trim()||'Name not recorded');
 return {people:[...people.values()],relationships:[...relations.values()],self_id:selfId,archive:true,live:true,read_only:true,tree:snapshot.tree,sources:snapshot.sources,claim_count:snapshot.claims.length};
}
