/* Chromium checks against actual, read-only-rendered administration pages. */
const fs=require('node:fs'),path=require('node:path'),http=require('node:http'),os=require('node:os'),assert=require('node:assert/strict'),{spawn}=require('node:child_process');
const root=path.resolve(__dirname,'..'),out=path.join(root,'artifacts/screenshots/platform-operations');
const files={'/style.css':'wp-content/plugins/pharmasure-tenancy/assets/css/platform-admin.css','/admin.js':'wp-content/plugins/pharmasure-tenancy/assets/js/platform-admin.js'};
for(const name of ['overview','tenants','licensing'])files[`/${name}`]=`artifacts/platform-${name}-preview.html`;
const server=http.createServer((req,res)=>{
 const file=files[req.url];if(!file){res.writeHead(404);res.end();return;}
 let data=fs.readFileSync(path.join(root,file));
 if(!req.url.includes('.'))data=data.toString().replace(/href="[^"]+platform-admin.css"/,'href="/style.css"').replace('</body>','<script src="/admin.js"></script></body>');
 res.setHeader('Content-Type',req.url.endsWith('.css')?'text/css':req.url.endsWith('.js')?'text/javascript':'text/html; charset=utf-8');res.end(data);
});
(async()=>{
 fs.mkdirSync(out,{recursive:true});await new Promise(r=>server.listen(0,'127.0.0.1',r));
 const profile=fs.mkdtempSync(path.join(os.tmpdir(),'pharmasure-platform-'));
 const executable=process.env.PHARMASURE_CHROME||'C:/Program Files/Google/Chrome/Application/chrome.exe';
 assert.ok(fs.existsSync(executable),'Set PHARMASURE_CHROME to an installed Chromium browser');
 const browser=spawn(executable,['--headless=new','--no-sandbox','--disable-gpu','--remote-debugging-port=9363',`--user-data-dir=${profile}`,'about:blank'],{windowsHide:true,stdio:'ignore'});
 let socket;
 try{
  let targets;for(let i=0;i<50;i++){try{targets=await(await fetch('http://127.0.0.1:9363/json/list')).json();break;}catch{await new Promise(r=>setTimeout(r,200));}}
  assert.ok(targets);socket=new WebSocket(targets.find(x=>x.type==='page').webSocketDebuggerUrl);await new Promise(r=>socket.addEventListener('open',r,{once:true}));
  let id=0;const pending=new Map();socket.addEventListener('message',e=>{const m=JSON.parse(e.data);if(pending.has(m.id)){const [resolve,reject]=pending.get(m.id);pending.delete(m.id);m.error?reject(Error(JSON.stringify(m.error))):resolve(m.result);}});
  const cdp=(method,params={})=>new Promise((resolve,reject)=>{pending.set(++id,[resolve,reject]);socket.send(JSON.stringify({id,method,params}));});
  const evaluate=async expression=>{const r=await cdp('Runtime.evaluate',{expression,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;};
  await cdp('Page.enable');const results=[];
  for(const page of ['overview','tenants','licensing']){
   await cdp('Page.navigate',{url:`http://127.0.0.1:${server.address().port}/${page}`});
   for(let i=0;i<50;i++){if(await evaluate('!!document.querySelector(".ps-platform-navigation")'))break;await new Promise(r=>setTimeout(r,100));}
   for(const width of [1920,1440,1024,768,390]){
    await cdp('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
    const check=await evaluate(`({overflow:document.documentElement.scrollWidth>innerWidth,links:document.querySelectorAll('.ps-platform-navigation a').length})`);
    assert.equal(check.overflow,false,`${page} ${width}: page overflows`);assert.equal(check.links,4);
    results.push({page,width,...check});
    if([1440,390].includes(width)){const shot=await cdp('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});fs.writeFileSync(path.join(out,`${page}-${width}.png`),Buffer.from(shot.data,'base64'));}
   }
   if(page==='licensing'){
    await evaluate('document.querySelector("[name=operation]").value="enterprise";document.querySelector("[name=operation]").dispatchEvent(new Event("change"))');
    assert.equal(await evaluate('document.querySelector("[name=enterprise_term]").options.length'),4,'all four paid Enterprise terms are offered');
    assert.equal(await evaluate('document.querySelector(".ps-enterprise-term").getClientRects().length>0'),true,'Enterprise terms appear for graduation and renewal');
    assert.equal(await evaluate('document.querySelector("[name=expires_on]").closest("label").getClientRects().length'),0,'Enterprise expiry is calculated rather than manually entered');
    assert.equal(await evaluate('document.querySelector(".ps-license-package").hidden'),true,'renewal hides package details');
    await evaluate('document.querySelector("[name=operation]").value="upgrade";document.querySelector("[name=operation]").dispatchEvent(new Event("change"))');
    assert.equal(await evaluate('document.querySelector(".ps-license-package").hidden'),false,'package settings appear for a package change');
    await evaluate('document.querySelector("[name=operation]").value="suspend";document.querySelector("[name=operation]").dispatchEvent(new Event("change"))');
    assert.equal(await evaluate('document.querySelector("[name=expires_on]").closest("label").getClientRects().length'),0,'suspension hides irrelevant expiry settings');
   }
  }
  fs.writeFileSync(path.join(out,'results.json'),JSON.stringify(results,null,2));console.log(`PASS: ${results.length} platform layouts; navigation, no page overflow and contextual package controls.`);
 }finally{socket?.close();browser.kill();server.close();}
})().catch(e=>{console.error(e);server.close();process.exitCode=1;});
