const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),assert=require('node:assert/strict'),{spawn}=require('node:child_process');
const root=path.resolve(__dirname,'..'),out=path.join(root,'artifacts/screenshots/corporate-landing');
const server={listen:(port,host,cb)=>cb(),close:()=>{}};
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
  await cdp('Page.enable');
  for(const width of [1440,768,390,320]){
   await cdp('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
   await cdp('Page.navigate',{url:process.env.PHARMASURE_VERIFY_URL || ('file:///'+path.join(root,'artifacts/corporate-landing-preview.html').replaceAll('\\','/'))});
   for(let i=0;i<50;i++){if(await evaluate('document.readyState==="complete" && !!document.querySelector(".pl-contact")'))break;await new Promise(r=>setTimeout(r,100));}
   const check=await evaluate(`({overflow:document.documentElement.scrollWidth>innerWidth,images:document.querySelectorAll('main img').length,grid:getComputedStyle(document.querySelector('.pl-hero-grid')).display,contacts:[...document.querySelectorAll('a[href*="wa.me"]')].map(a=>new URL(a.href).pathname),login:[...document.querySelectorAll('a')].filter(a=>a.textContent.includes('Sign in')).every(a=>new URL(a.href).pathname==='/wp-login.php')})`);
   assert.equal(check.overflow,false,`${width}: overflow`);assert.equal(check.images,0);assert.equal(check.grid,'grid');assert.equal(check.contacts.length,3);assert.ok(check.contacts.every(x=>x==='/263772119106'));assert.ok(check.login);
   const shot=await cdp('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});fs.writeFileSync(path.join(out,`${width}.png`),Buffer.from(shot.data,'base64'));
   console.log(`PASS ${width}px: no overflow, no illustrations, correct WhatsApp and login destinations.`);
  }
 }finally{socket?.close();browser.kill();server.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});