(() => {
  const wrap=document.getElementById('rxItems'), field=document.getElementById('rxContent');
  if (!wrap || !field) return;
  const template=wrap.firstElementChild.cloneNode(true);
  function appendEntries() {
    const entries=[];
    for(const row of wrap.querySelectorAll('.rx-item')){
      const values=['drug','dose','directions','quantity'].map(k=>row.querySelector('[data-rx="'+k+'"]').value.trim());
      if(values.every(v=>!v))continue;
      if(values.some(v=>!v)){document.getElementById('rxError').textContent='Lengkapi nama, dosis, aturan pakai, dan jumlah pada setiap baris.';return false;}
      entries.push('R/ '+values[0]+'   No. '+values[3]+'\nS. '+values[1]+'; '+values[2]);
    }
    if(entries.length){
      field.value=(field.value.trim()?field.value.trim()+'\n\n':'')+entries.join('\n\n');
      wrap.replaceChildren(template.cloneNode(true));
    }
    document.getElementById('rxError').textContent='';
    return true;
  }
  document.getElementById('rxAdd').addEventListener('click',()=>{const item=template.cloneNode(true);wrap.append(item);item.querySelector('input').focus();});
  wrap.addEventListener('click',event=>{const remove=event.target.closest('[data-rx-remove]');if(!remove)return;remove.closest('.rx-item').remove();if(!wrap.children.length)wrap.append(template.cloneNode(true));});
  document.getElementById('rxAppend').addEventListener('click',appendEntries);
  field.form.addEventListener('submit',event=>{if(!appendEntries())event.preventDefault();});
})();
