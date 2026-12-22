function isMobileSidebar(){
  return window.matchMedia('(max-width: 920px)').matches;
}

function setMenuButton(open){
  const btn = document.querySelector('.menu-toggle');
  if(btn){
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
}

function openSidebar(){
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  if(!sidebar) return;

  if(isMobileSidebar()){
    sidebar.classList.remove('hidden');
    sidebar.classList.add('open');
    if(backdrop) backdrop.classList.add('open');
    document.body.classList.add('sidebar-lock');
    setMenuButton(true);
  }else{
    sidebar.classList.remove('hidden');
    setMenuButton(true);
  }
}

function closeSidebar(){
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  if(!sidebar) return;

  if(isMobileSidebar()){
    sidebar.classList.remove('open');
    if(backdrop) backdrop.classList.remove('open');
    document.body.classList.remove('sidebar-lock');
    setMenuButton(false);
  }else{
    sidebar.classList.add('hidden');
    setMenuButton(false);
  }
}

function toggleSidebar(){
  const sidebar = document.getElementById('sidebar');
  if(!sidebar) return;

  if(isMobileSidebar()){
    if(sidebar.classList.contains('open')) closeSidebar();
    else openSidebar();
  }else{
    sidebar.classList.toggle('hidden');
    setMenuButton(!sidebar.classList.contains('hidden'));
  }
}

document.addEventListener('DOMContentLoaded', function(){
  const sidebar = document.getElementById('sidebar');
  if(!sidebar) return;

  if(isMobileSidebar()){
    sidebar.classList.remove('hidden');
    sidebar.classList.remove('open');
    setMenuButton(false);
  }else{
    setMenuButton(!sidebar.classList.contains('hidden'));
  }

  sidebar.querySelectorAll('.side-nav a').forEach(function(link){
    link.addEventListener('click', function(){
      if(isMobileSidebar()) closeSidebar();
    });
  });
});

document.addEventListener('keydown', function(e){
  if(e.key === 'Escape' && isMobileSidebar()) closeSidebar();
});

window.addEventListener('resize', function(){
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  if(!sidebar) return;

  if(isMobileSidebar()){
    sidebar.classList.remove('hidden');
    sidebar.classList.remove('open');
    if(backdrop) backdrop.classList.remove('open');
    document.body.classList.remove('sidebar-lock');
    setMenuButton(false);
  }else{
    sidebar.classList.remove('open');
    if(backdrop) backdrop.classList.remove('open');
    document.body.classList.remove('sidebar-lock');
    setMenuButton(!sidebar.classList.contains('hidden'));
  }
});

function toggleNavGroup(button){
  const group = button.closest('.nav-group');
  if(!group) return;
  const sub = group.querySelector('.nav-sub');
  const key = group.getAttribute('data-nav-group') || button.textContent.trim().toLowerCase();
  const open = !group.classList.contains('open');
  group.classList.toggle('open', open);
  button.setAttribute('aria-expanded', open ? 'true' : 'false');
  if(sub) sub.hidden = !open;
  try { localStorage.setItem('ams.nav.' + key, open ? 'open' : 'closed'); } catch(e) {}
}

function restoreNavGroups(){
  document.querySelectorAll('.nav-group').forEach(function(group){
    const btn = group.querySelector('.nav-toggle');
    const sub = group.querySelector('.nav-sub');
    const key = group.getAttribute('data-nav-group') || '';
    let state = 'closed';
    try { state = localStorage.getItem('ams.nav.' + key) || 'closed'; } catch(e) {}
    const isActive = !!group.querySelector('a[href="' + window.location.pathname + '"]');
    const open = state === 'open' || isActive;
    group.classList.toggle('open', open);
    if(btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if(sub) sub.hidden = !open;
  });
}

document.addEventListener('DOMContentLoaded', restoreNavGroups);

document.addEventListener('DOMContentLoaded',function(){
  document.querySelectorAll('.nav-group').forEach(function(group){
    if(group.querySelector('a.active') || (group.dataset.navGroup==='documents' && /medical_letters\.php|document\.php/.test(location.pathname))){
      group.classList.add('open');const sub=group.querySelector('.nav-sub');const toggle=group.querySelector('.nav-toggle');
      if(sub)sub.hidden=false;if(toggle)toggle.setAttribute('aria-expanded','true');
    }
  });
});
