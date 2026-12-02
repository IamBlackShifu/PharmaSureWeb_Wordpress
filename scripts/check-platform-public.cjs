/* Public endpoints must require authentication; live assets must match the release. */
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
(async()=>{
 const base='https://pharmasure.wasmer.app',results=[];
 for(const page of ['pharmasure-admin','pharmasure-tenants','pharmasure-licenses','pharmasure-add-tenant']){
  const response=await fetch(`${base}/wp-admin/network/admin.php?page=${page}`,{redirect:'manual'});
  assert.equal(response.status,302);assert.ok(response.headers.get('location')?.includes('/wp-login.php'));
  results.push({page,status:response.status,requires_login:true});
 }
 for(const asset of ['wp-content/plugins/pharmasure-core/assets/js/app.js','wp-content/plugins/pharmasure-core/assets/css/crisp-theme.css','wp-content/plugins/pharmasure-tenancy/assets/css/platform-admin.css','wp-content/plugins/pharmasure-tenancy/assets/js/platform-admin.js']){
  const response=await fetch(`${base}/${asset}?verify=${Date.now()}`);assert.equal(response.status,200);
  const hash=data=>crypto.createHash('sha256').update(data).digest('hex');
  const packaged=path.join(__dirname,'../dist/wasmer-usability/app',asset);
  assert.equal(hash(Buffer.from(await response.arrayBuffer())),hash(fs.readFileSync(packaged)),`${asset} must match the deployed package`);
  results.push({asset,matches_release:true});
 }
 fs.writeFileSync(path.join(__dirname,'../artifacts/platform-public-verification.json'),JSON.stringify({verified_at_utc:new Date().toISOString(),results},null,2));
 console.log('PASS: four platform pages require sign-in; four live assets match the release.');
})().catch(error=>{console.error(error.message);process.exitCode=1;});
