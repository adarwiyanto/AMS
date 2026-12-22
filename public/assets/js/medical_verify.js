import {MedicalPdfViewer} from './medical_pdf_viewer.js';
const dialog=document.getElementById('softcopyDialog');
if(dialog){
  const open=document.getElementById('showSoftcopy'),close=document.getElementById('closeSoftcopy');
  const form=document.getElementById('softcopyForm'),code=document.getElementById('accessCode');
  const viewer=new MedicalPdfViewer(document.getElementById('softcopyViewer'));
  open.addEventListener('click',()=>{dialog.showModal();code.focus();});
  close.addEventListener('click',()=>dialog.close());
  form.addEventListener('submit',event=>{
    if(event.submitter?.name==='download'||event.submitter?.name==='print_job')return;
    event.preventDefault();viewer.load(form.action,{method:'POST',body:new FormData(form)});
  });
  dialog.addEventListener('close',()=>{viewer.clear();code.value='';open.focus();});
}
