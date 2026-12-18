</main></div></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script>
document.querySelector('[data-sidebar-toggle]')?.addEventListener('click',()=>document.body.classList.toggle('sidebar-open'));
document.addEventListener('click',event=>{if(document.body.classList.contains('sidebar-open')&&!event.target.closest('.admin-sidebar')&&!event.target.closest('[data-sidebar-toggle]'))document.body.classList.remove('sidebar-open')});
document.querySelectorAll('[data-confirm]').forEach(form=>form.addEventListener('submit',event=>{if(!confirm(form.dataset.confirm)){event.preventDefault()}}));
</script></body></html>
