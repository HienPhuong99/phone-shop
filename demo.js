(function(){
  var BASE='/phone-shop', MAP=window.DEMO_MAP||{}, ITEMS=window.DEMO_ITEMS||[];
  function canon(s){var o=[];new URLSearchParams(s).forEach(function(v,k){if(v==='')return;k=k.replace(/\[\d*\]$/,'');if(k==='q')v=v.trim().toLowerCase().replace(/\s+/g,' ');if(k==='slugs')v=v.split(',').sort().join(',');if(k==='page'&&v==='1')return;o.push(k+'='+v)});return o.sort().join('&')}
  var path=location.pathname.replace(/\/+$/,'').slice(BASE.length)||'/', q=canon(location.search), miss=false;
  if(q){var to=MAP[path+'?'+q];if(to){location.replace(BASE+to+location.hash);return}miss=/^\/(san-pham|tim-kiem|so-sanh|tin-tuc)$/.test(path)}
  function norm(s){return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/đ/g,'d')}
  var real=window.fetch;window.fetch=function(u,o){var s=String(u&&u.url||u),x=new URL(s,location.href),d=null;
    if(/\/tim-kiem\/goi-y$/.test(x.pathname)){var w=norm(x.searchParams.get('q')||'').split(/\s+/).filter(Boolean),m=ITEMS.filter(function(i){var n=norm(i.name);return w.every(function(t){return n.indexOf(t)>-1})});d={products:m.slice(0,6),total:m.length}}
    if(/\/da-xem-gan-day$/.test(x.pathname)){var l=(x.searchParams.get('slugs')||'').split(',');d={products:l.map(function(g){return ITEMS.find(function(i){return i.slug===g})}).filter(Boolean)}}
    return d?Promise.resolve(new Response(JSON.stringify(d),{headers:{'Content-Type':'application/json'}})):real.apply(this,arguments)};
  var t;function toast(m){var e=document.getElementById('demo-toast');if(!e){e=document.createElement('div');e.id='demo-toast';e.setAttribute('role','status');e.style.cssText='position:fixed;left:16px;right:16px;bottom:96px;margin:auto;max-width:420px;z-index:9999;background:#0f172a;color:#fff;padding:14px 18px;border-radius:14px;font:500 15px/1.45 Inter,system-ui,sans-serif;box-shadow:0 10px 30px rgba(0,0,0,.3);text-align:center';document.body.appendChild(e)}e.textContent=m;e.style.display='block';clearTimeout(t);t=setTimeout(function(){e.style.display='none'},4500)}
  document.addEventListener('submit',function(e){var f=e.target;if((f.getAttribute('method')||'get').toLowerCase()!=='post')return;e.preventDefault();e.stopImmediatePropagation();
    var a=new URL(f.action,location.href).pathname.replace(/\/+$/,'').slice(BASE.length);
    if(a==='/gio-hang'){location.href=BASE+'/gio-hang/';return}
    toast('Đây là bản xem thử giao diện. Đặt hàng, đăng nhập và lưu dữ liệu chỉ chạy trên web thật.')},true);
  document.addEventListener('DOMContentLoaded',function(){var b=document.createElement('div');b.style.cssText='background:#fff4e5;color:#7a3e00;text-align:center;font:600 13px/1.4 Inter,system-ui,sans-serif;padding:8px 14px;border-bottom:1px solid #f5d6ad';
    b.textContent=/^\/(gio-hang|thanh-toan)$/.test(path)?'Bản xem thử: giỏ hàng này là ví dụ cố định, không đặt hàng được':'Bản xem thử giao diện: giá, số lượng và thông tin shop là số liệu mẫu, chưa bán hàng';document.body.insertBefore(b,document.body.firstChild);
    if(miss)toast('Bản xem thử chưa dựng sẵn kết quả cho lựa chọn này, nên đang hiện trang chung.')});
})();
