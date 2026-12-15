const {chromium}=require('playwright');
const shots=[["01-hook",3.15,"s1"],["02-pink",4.66,"s2",1],["03-black",5.6,"s2",2],["04-brown",6.54,"s2",3],["05-burgundy",7.47,"s2",4],["06-beige",8.41,"s2",5],["07-navy",9.34,"s2",6],["08-all-colours",11.2,"s3"],["09-sizes",14.95,"s4"],["10-instalments",18.7,"s5"],["11-order",22.45,"s6"]];
(async()=>{const b=await chromium.launch();const p=await b.newPage({viewport:{width:1080,height:1920}});
await p.goto('file://'+process.cwd()+'/index.html');await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(500);
for(const [name,t,clip,slide] of shots){
 await p.evaluate(([t,clip,slide])=>{
  window.__timelines.main.seek(t,false);
  document.querySelectorAll('#root > .clip').forEach(c=>{c.style.visibility=(c.id===clip||(c.id==='brandwrap'&&t>3.75&&t<15))?'visible':'hidden'});
  document.getElementById('flash').style.opacity=0;
  if(slide) for(let i=1;i<=6;i++){const s=document.getElementById('sl'+i); s.style.visibility=i===slide?'visible':'hidden';}
 },[t,clip,slide]);
 await p.waitForTimeout(150);
 await p.screenshot({path:'story-images/'+name+'.jpg',type:'jpeg',quality:92});
}
await b.close()})();
