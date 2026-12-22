import {MedicalPdfViewer} from './medical_pdf_viewer.js';
const dialog=document.getElementById('softcopyDialog');
if(dialog){
  const open=document.getElementById('showSoftcopy'),close=document.getElementById('closeSoftcopy');
  const form=document.getElementById('softcopyForm'),code=document.getElementById('accessCode');
  const legacy=document.getElementById('legacyCode');
  function configureCode(){
    const old=legacy.checked;
    code.maxLength=old?16:6;code.pattern=old?'[0-9a-fA-F]{16}':'[0-9]{6}';
    code.inputMode=old?'text':'numeric';code.placeholder=old?'16 karakter':'6 angka';
    code.value='';viewer.clear();
  }
  const viewer=new MedicalPdfViewer(document.getElementById('softcopyViewer'));
  legacy.addEventListener('change',configureCode);
  open.addEventListener('click',()=>{dialog.showModal();code.focus();});
  close.addEventListener('click',()=>dialog.close());
  form.addEventListener('submit',event=>{
    if(event.submitter?.name==='download'||event.submitter?.name==='print_job')return;
    event.preventDefault();viewer.load(form.action,{method:'POST',body:new FormData(form)});
  });
  dialog.addEventListener('close',()=>{legacy.checked=false;configureCode();open.focus();});
}
