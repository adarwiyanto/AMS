const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const {chromium} = require('playwright');
const root = path.resolve(__dirname,'..');
const fixture = fs.readFileSync(path.join(root,'pdf-fixtures/health.pdf'));
const html = `<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/public/assets/css/medical_documents.css"></head><body>
<button id="showSoftcopy">Lihat Soft Copy</button><dialog id="softcopyDialog" class="verify-dialog"><button id="closeSoftcopy">Tutup</button><form action="/fixture.pdf" id="softcopyForm" method="post"><input id="accessCode" name="code" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric"><label><input id="legacyCode" type="checkbox">Kode lama</label><button id="preview">Buka PDF</button></form><div class="ams-pdf-viewer" id="softcopyViewer"></div></dialog><div class="ams-pdf-viewer" data-pdf-url="/fixture.pdf"></div><script type="module" src="/public/assets/js/medical_verify.js"></script></body></html>`;
const server = http.createServer((req,res)=>{
  if(req.url==='/'){
    res.writeHead(200,{'Content-Type':'text/html','Content-Security-Policy':"default-src 'none'; style-src 'self'; script-src 'self'; connect-src 'self'; worker-src 'self'; font-src 'self'; frame-src 'none'; form-action 'self'; base-uri 'none'"});
    return res.end(html);
  }
  if(req.url==='/fixture.pdf'){
    res.writeHead(200,{'Content-Type':'application/pdf','Cache-Control':'no-store'});return res.end(fixture);
  }
  const allowed=/^\/public\/assets\/(?:js\/medical_(?:pdf_viewer|verify)\.js|css\/medical_documents\.css|vendor\/pdfjs\/(?:pdf(?:\.worker)?\.min\.mjs|standard_fonts\/LiberationSans-(?:Regular|Bold)\.ttf))$/;
  if(!allowed.test(req.url)){res.writeHead(404);return res.end();}
  const file=path.join(root,req.url);
  const mime=file.endsWith('.css')?'text/css':file.endsWith('.ttf')?'font/ttf':'application/javascript';
  fs.readFile(file,(err,bytes)=>{if(err){res.writeHead(404);return res.end();}res.writeHead(200,{'Content-Type':mime});res.end(bytes);});
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 let browser;
 try{
  browser=await chromium.launch({headless:true,args:['--no-sandbox']});
  for(const viewport of [{width:1000,height:850},{width:390,height:844}]){
   const page=await browser.newPage({viewport});
   page.on('console',m=>{if(m.type()==='error'||m.type()==='warning')console.log('Browser',m.type(),m.text());});
   page.on('pageerror',e=>console.log('Page error',e.message));
   await page.goto('http://127.0.0.1:'+server.address().port);
   async function check(selector){
     await page.waitForFunction(sel=>{
       const h=document.querySelector(sel);
       return h?.querySelector('[data-pages]')?.textContent==='1 / 1'&&h.querySelector('[data-message]')?.textContent==='';
     },selector,{timeout:20000});
     const drawn=await page.locator(selector+' canvas').evaluate(c=>{
       const data=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
       for(let i=0;i<data.length;i+=4)if(data[i]<100&&data[i+1]<100&&data[i+2]<100)return true;
       return false;
     });
     assert(drawn,selector+' canvas is blank');
   }
   await check('[data-pdf-url]');
   await page.click('#showSoftcopy');
   assert.equal(await page.getAttribute('#accessCode','maxlength'),'6');
   await page.fill('#accessCode','083729');await page.click('#preview');
   await check('#softcopyViewer');
   await page.check('#legacyCode');
   assert.equal(await page.getAttribute('#accessCode','maxlength'),'16');
   await page.fill('#accessCode','ABCDEF0123456789');await page.click('#preview');
   await check('#softcopyViewer');
   await page.screenshot({path:path.join(root,'pdf-fixtures','modal-'+viewport.width+'.png')});
   await page.click('#closeSoftcopy');
   await page.waitForFunction(()=>document.getElementById('accessCode').value==='');
   assert.equal(await page.inputValue('#accessCode'),'');
   await page.close();
  }
  console.log('PDF.js internal and QR modal render (desktop/mobile) OK');
 }finally{if(browser)await browser.close();server.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
