/* Shared PDF canvas viewer for internal documents and the QR access modal. */
const assets = new URL('../vendor/pdfjs/', import.meta.url);
let pdfjsPromise;
function library(){
  return pdfjsPromise ||= import(new URL('pdf.min.mjs',assets)).then(mod=>{
    mod.GlobalWorkerOptions.workerSrc=new URL('pdf.worker.min.mjs',assets).href;
    return mod;
  });
}
export class MedicalPdfViewer {
  constructor(host){
    this.host=host;this.current=1;this.serial=0;
    host.innerHTML='<div class="ams-pdf-controls"><button type="button" data-prev aria-label="Halaman sebelumnya">‹</button><span data-pages>—</span><button type="button" data-next aria-label="Halaman berikutnya">›</button><span data-message role="status"></span></div><div class="ams-pdf-paper"><canvas aria-label="Halaman dokumen PDF"></canvas></div>';
    this.canvas=host.querySelector('canvas');this.paper=host.querySelector('.ams-pdf-paper');
    this.message=host.querySelector('[data-message]');this.pages=host.querySelector('[data-pages]');
    this.prev=host.querySelector('[data-prev]');this.next=host.querySelector('[data-next]');
    this.prev.onclick=()=>this.go(-1);this.next.onclick=()=>this.go(1);this.buttons();
  }
  buttons(){
    this.prev.disabled=!this.pdf||this.current<=1;
    this.next.disabled=!this.pdf||this.current>=this.pdf.numPages;
    this.pages.textContent=this.pdf?this.current+' / '+this.pdf.numPages:'—';
  }
  clear(){
    ++this.serial;this.controller?.abort();this.renderTask?.cancel();this.task?.destroy().catch(()=>{});
    this.controller=this.renderTask=this.task=this.pdf=null;
    this.canvas.width=this.canvas.height=0;this.current=1;this.message.textContent='';this.buttons();
  }
  async load(url, options={}){
    this.clear();const serial=this.serial;this.message.textContent='Memuat PDF…';
    const ctl=new AbortController();this.controller=ctl;
    try{
      const response=await fetch(url,{...options,cache:'no-store',credentials:'same-origin',signal:ctl.signal});
      if(!response.ok)throw Error(response.status===403?'Kode akses tidak valid.':response.status===429?'Terlalu banyak percobaan. Coba lagi nanti.':response.status===422?'Preview tidak dapat dibuat. Periksa isi surat, batas halaman, dan lampiran.':'Dokumen tidak tersedia (HTTP '+response.status+').');
      if(!response.headers.get('content-type')?.includes('application/pdf'))throw Error('Server tidak mengembalikan PDF.');
      const bytes=await response.arrayBuffer(),mod=await library();
      if(serial!==this.serial)return;
      this.task=mod.getDocument({data:bytes,standardFontDataUrl:new URL('standard_fonts/',assets).href,useWasm:false,isEvalSupported:false,useSystemFonts:false,disableFontFace:true,enableXfa:false});
      const pdf=await this.task.promise;
      if(serial!==this.serial)return;
      this.pdf=pdf;await this.render(serial);
    }catch(error){
      if(serial===this.serial){this.message.textContent=error.message||'PDF gagal dimuat.';this.buttons();}
    }
  }
  async go(step){
    if(!this.pdf)return;
    const target=this.current+step;
    if(target<1||target>this.pdf.numPages)return;
    this.current=target;await this.render(this.serial);
  }
  async render(serial){
    const version=(this.renderVersion||0)+1;this.renderVersion=version;
    this.renderTask?.cancel();
    this.buttons();this.message.textContent='Memuat halaman…';
    try{
      const page=await this.pdf.getPage(this.current);
      if(serial!==this.serial||version!==this.renderVersion)return;
      const v=page.getViewport({scale:1});
      const css=Math.min(1.55,Math.max(240,this.paper.clientWidth-26)/v.width);
      const scale=Math.min(css*Math.min(devicePixelRatio||1,2),8192/v.height,8192/v.width,Math.sqrt(12000000/(v.width*v.height)));
      const viewport=page.getViewport({scale});
      // Each render owns its canvas: a canceled render cannot overwrite the new page.
      const canvas=document.createElement('canvas');canvas.setAttribute('aria-label','Halaman '+this.current);
      canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
      canvas.style.width=Math.floor(v.width*css)+'px';
      this.canvas.replaceWith(canvas);this.canvas=canvas;
      this.renderTask=page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,canvas});
      await this.renderTask.promise;
      if(serial===this.serial&&version===this.renderVersion)this.message.textContent='';
    }catch(e){if(serial===this.serial&&version===this.renderVersion&&e.name!=='RenderingCancelledException')this.message.textContent='Halaman gagal dirender.';}
  }
}
for(const host of document.querySelectorAll('[data-pdf-url]')){
  const viewer=new MedicalPdfViewer(host);viewer.load(host.dataset.pdfUrl);
}
