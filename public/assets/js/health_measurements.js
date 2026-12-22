(() => {
  const h=document.querySelector('#height_cm'),w=document.querySelector('#weight_kg'),b=document.querySelector('#bmi_display');
  if(!h||!w||!b)return;
  function update(){const x=h.valueAsNumber,y=w.valueAsNumber;b.value=x>0&&y>0?(y/(x/100)**2).toFixed(1):'';}
  h.addEventListener('input',update);w.addEventListener('input',update);update();
})();
