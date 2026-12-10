import {readFile,mkdir,writeFile,copyFile} from 'node:fs/promises';
const types={'.html':'text/html; charset=utf-8','.css':'text/css; charset=utf-8','.js':'text/javascript; charset=utf-8'};
const files=['app.html','assets/app.css','assets/responsive.css','assets/archive.css','assets/app.js','assets/archive.js','assets/access.js'];
const assets={};for(const file of files){const ext=file.slice(file.lastIndexOf('.'));assets[file==='app.html'?'/':'/'+file]={body:await readFile('web/'+file,'utf8'),type:types[ext]}}
let server=await readFile('worker/server.mjs','utf8');server=server.replace("import {projectTree} from './projection.mjs';",await readFile('worker/projection.mjs','utf8'));
server=server.replace("import {readFamilyBackend} from './backend.mjs';",await readFile('worker/backend.mjs','utf8'));
server=server.replace("import {AccountError,accountToken,familyRpc,familyAccount,passwordAction} from './accounts.mjs';",await readFile('worker/accounts.mjs','utf8'));
const entry=server+'\nconst embeddedAssets='+JSON.stringify(assets)+';\nexport default {fetch(request,env,ctx){return serve(request,env,ctx,embeddedAssets)}};\n';
await mkdir('dist/server',{recursive:true});await mkdir('dist/.openai',{recursive:true});
await writeFile('dist/server/index.js',entry);await copyFile('.openai/hosting.json','dist/.openai/hosting.json');
console.log('Built private Family Tree Worker without embedding family records or credentials.');
