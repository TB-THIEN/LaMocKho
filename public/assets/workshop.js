(() => {
    'use strict';
    const root = document.querySelector('#workshop'), modal = document.querySelector('#work-modal');
    const $ = (s,p=modal) => p.querySelector(s);
    const esc = x => String(x ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmt = n => n==null ? '—' : Number(n).toLocaleString('vi-VN',{maximumFractionDigits:5});
    const money = n => n==null?'—':fmt(n)+' đ';
    const date = d => d?.slice(0,10).split('-').reverse().join('/') || '—';
    const sum = (arr,fn) => arr.reduce((n,x)=>n+Number(fn(x)),0);
    const pct = (n,d) => d ? Math.min(n===d?100:99,Math.round(100*n/d)):0;
    const button = (text,action,id='',primary=false) => `<button type="button" class="${primary?'primary':''}" data-act="${action}" data-id="${esc(id)}">${esc(text)}</button>`;
    const input = (label,name,v='',type='text',extra='required') => `<label>${label}<input type="${type}" name="${name}" value="${esc(v)}" ${extra}></label>`;
    const num = (label,name,v='',min=1,step=1,required=true) => input(label,name,v,'number',`min="${min}" step="${step}" ${required?'required':''}`);
    const opts = (entries,v='') => entries.map(([id,text])=>`<option value="${esc(id)}" ${String(id)===String(v)?'selected':''}>${esc(text)}</option>`).join('');
    const select = (label,name,entries,v='',empty='Chọn…',required=true) => `<label>${label}<select name="${name}" ${required?'required':''}>${opts([['',empty],...entries],v)}</select></label>`;
    const table = (heads,rows,empty='Chưa có dữ liệu')=>`<div class="w-scroll"><table class="w-table"><thead><tr>${heads.map(h=>`<th>${h}</th>`).join('')}</tr></thead><tbody>${rows||`<tr><td class="w-empty" colspan="${heads.length}">${empty}</td></tr>`}</tbody></table></div>`;
    const panel = (title,html,actions='')=>`<section class="w-panel"><header class="w-head w-row"><h2>${title}</h2>${actions}</header>${html}</section>`;
    const photo = src => src?`<img class="w-photo" loading="lazy" src="${esc(src)}" alt="Ảnh mẫu">`:'<small>Chưa có ảnh</small>';
    const dims = m => `${fmt(m.x)} × ${fmt(m.y)} × ${fmt(m.z)} mm`;
    const lotLabel = l => `${l.vat_tu_ten} · ${l.type==='wood'?`${+l.dai_mm}×${+l.rong_mm}×${+l.day_mm} mm · `:''}${money(l.don_gia)}/${l.type==='wood'?'phôi':'lít'} · còn ${fmt(l.kha_dung)} · ${l.ma_lo}`;
    const workerOptions = () => board.workers.map(w=>[w.id,`${w.ten} · ${groups[w.nhom_tho]||'Chưa có nhóm'}`]);
    const groups = {CHINH:'Chính',PHU:'Phụ',SON:'Sơn'};
    const colors = ['#256ac0','#c67719','#736e5e','#8052b4','#148b81','#ae426e','#527a24','#29798b','#725c9e','#995427','#12725b','#1c6277'];
    let board,catalog,sale,manage,stock,submit,back,filters={},sequence=0;
    async function api(path,body) {
        const res=await fetch(`${root.dataset.base}/${path}`,{method:body?'POST':'GET',body,headers:{'Accept':'application/json','X-CSRF-TOKEN':document.querySelector('[name=csrf-token]').content}});
        const data=await res.json().catch(()=>({message:'Hãy đăng nhập lại rồi thử tiếp.'}));
        if(!res.ok) throw Error(data.errors?Object.values(data.errors).flat().join(' '):data.message);
        return data;
    }
    function error(e) {
        if(modal.open) $('.w-error').textContent=e.message;
        else root.insertAdjacentHTML('afterbegin',`<div class="w-error">${esc(e.message)}</div>`);
    }
    function show(title,html,label='',save=null,previous=null) {
        submit=save; back=previous;
        modal.innerHTML=`<form><header class="w-head w-row"><h2 id="work-title">${esc(title)}</h2>${button('Đóng','close')}</header><div class="w-body">${html}</div><div role="alert" class="w-error"></div><footer class="w-flex">${previous?button('Quay lại','back'):''}${label?`<button class="primary" type="submit">${label}</button>`:''}</footer></form>`;
        if(!modal.open) modal.showModal();
        $('button').focus();
    }
    modal.addEventListener('submit',async e=>{
        e.preventDefault(); if(!submit) return;
        const btn=$('[type=submit]'); if(btn.disabled) return;
        btn.disabled=true; $('.w-error').textContent='';
        try {await submit(new FormData(e.target));} catch(e){error(e);} finally {btn.disabled=false;}
    });
    async function load() {
        board=await api('board');
        manage=['ADMIN','QUAN_LY'].includes(board.role); sale=manage||board.role==='SALE'; stock=manage||board.role==='KHO';
        draw();
    }
    async function mutate(path,data,returnToOrder=true) {
        const result=await api(path,data);
        if(path==='orders') filters={order:result.id};
        catalog=null; modal.close(); await load();
        document.dispatchEvent(new Event('workshop:updated'));
        if(returnToOrder) detail(result.id);
        else if(path==='stock') inventory();
    }
    const delivered=o=>o.status==='DA_GIAO';
    const ready=o=>o.lines.every(l=>l.dat===l.m.qty);
    const keys=l=>l.job?Object.keys(l.steps):Object.keys(board.steps).slice(0,8);
    const done=(o,l,key)=>key==='qc'?l.dat:key==='delivery'?(delivered(o)?l.m.qty:0):l.steps[key]?.done||0;
    const qty=o=>sum(o.lines,l=>l.m.qty);
    const progress=o=>sum(o.lines,l=>(sum(keys(l),k=>done(o,l,k))+l.dat)/(keys(l).length+1));
    const bar=(n,d,tone='',name='')=>`<div class="w-bar" style="--tone:${tone||'#227e92'}"><div class="w-row"><span>${name}</span><span>${name?`${fmt(n)} / ${fmt(d)} ·`:`${fmt(n)}/${fmt(d)}`} <b>${pct(n,d)}%</b></span></div><span class="w-track"><i style="width:${pct(n,d)}%"></i></span></div>`;
    const days=o=>Math.round((Date.parse(o.due)-Date.parse(board.today))/86400000);
    function risk(o) {
        if(delivered(o)) return '';
        if(days(o)<0) return `Trễ ${-days(o)} ngày`;
        const problems=o.lines.flatMap(l=>l.warnings);
        if(problems.length) return problems[0];
        if(days(o)<=3) return days(o)?`Còn ${days(o)} ngày`:'Đến hạn hôm nay';
        return '';
    }
    function draw() {
        if(board.role==='XUONG')return workerBoard();
        const all=board.orders, orders=all.filter(o=>(!filters.customer||o.customer_id==filters.customer)&&(!filters.order||o.id==filters.order)&&(!filters.month||o.due.startsWith(filters.month))&&(!filters.state||({open:!delivered(o),done:delivered(o),risk:!!risk(o),ready:ready(o)&&!delivered(o)})[filters.state]));
        const filter=(key,title,values)=>`<select aria-label="${title}" data-filter="${key}">${opts([['',title],...values],filters[key])}</select>`;
        const rows=orders.flatMap(o=>o.lines.map(l=>({o,l})));
        const stages=Object.entries({...board.steps,qc:'Kiểm tra',delivery:'Giao hàng'}).filter(([k])=>!['dem','phu_kien'].includes(k)||rows.some(({l})=>l.steps[k]));
        const due=orders.filter(o=>!delivered(o)&&days(o)>=0&&days(o)<=30), attention=orders.filter(risk);
        const event=(o,warn)=>`<button type="button" class="w-event" data-act="detail" data-id="${o.id}"><span class="${warn?'w-warn':''}">${date(o.due).slice(0,5)}</span><span>${esc(o.ma)}<small>${esc(warn?risk(o):o.customer)}</small></span><b>${pct(progress(o),qty(o))}%</b></button>`;
        const total=sum(orders,qty), completion=pct(sum(orders,progress),total);
        const cards=[['Lệnh đang chạy',rows.filter(({l})=>l.issued&&l.dat<l.m.qty).length,'Đã xuất vật tư'],['Số lượng đặt',fmt(total),`${orders.length} đơn · ${rows.length} mẫu`],['Hoàn thành',`${completion}%`,'Theo sản lượng từng bước'],['Chờ giao',orders.filter(o=>ready(o)&&!delivered(o)).length,'Đã qua QC'],['Cần chú ý',attention.length,`${orders.filter(delivered).length} đơn đã giao`]];
        const matrix=orders.map(o=>`<tr class="w-total"><td colspan="3">${button(o.ma,'detail',o.id)}　${esc(o.customer)}</td><td>${qty(o)}</td><td colspan="${stages.length}">${bar(+progress(o).toFixed(2),qty(o),'#156680',delivered(o)?'Đã giao':ready(o)?'Chờ giao':'Tiến độ sản xuất')}</td></tr>`+o.lines.map(l=>`<tr><td>${date(o.due)}</td><td>${photo(l.m.image)}</td><td>${esc(l.m.name)}<small>${esc(l.job||'Chờ duyệt kỹ thuật')}</small></td><td>${l.m.qty}</td>${stages.map(([k],i)=>`<td class="w-stage" style="--tone:${colors[i]}">${['qc','delivery'].includes(k)||keys(l).includes(k)?bar(done(o,l,k),l.m.qty,colors[i]):'—'}</td>`).join('')}</tr>`).join('')).join('');
        root.innerHTML=`<div class="w-panel w-pad w-row"><div class="w-flex">${filter('customer','Tất cả khách hàng',[...new Map(all.map(o=>[o.customer_id,o.customer]))])}${filter('order','Tất cả đơn',all.map(o=>[o.id,o.ma]))}${filter('month','Mọi tháng giao',[...new Set(all.map(o=>o.due.slice(0,7)))].map(m=>[m,m.split('-').reverse().join('/')]))}${filter('state','Mọi trạng thái',[['open','Chưa giao'],['done','Đã giao'],['risk','Cần chú ý'],['ready','Chờ giao']])}</div><div class="w-flex">${button('Việc theo thợ','tasks')}${sale?button('Thư viện mẫu','catalog'):''}${board.role!=='XUONG'?button('Phôi gỗ & sơn','stock'):''}${sale?button('+ Tạo đơn hàng','new','',true):''}</div></div>
        <div class="w-kpis">${cards.map(([name,value,caption],i)=>`<section class="w-panel" style="${i>2?'--tone:#b34a38':''}">${name}<strong>${value}</strong><small>${caption}</small></section>`).join('')}</div>
        <div class="w-summary">${panel('Tiến độ toàn xưởng',`<div class="w-pad">${stages.map(([k,label],i)=>bar(sum(rows,({o,l})=>done(o,l,k)),sum(rows,({l})=>['qc','delivery'].includes(k)||keys(l).includes(k)?l.m.qty:0),colors[i],label)).join('')}</div>`)}${panel('Lịch giao trong 30 ngày',due.map(o=>event(o,false)).join('')||'<p class="w-empty">Chưa có đơn sắp giao.</p>')}${panel('Đơn cần chú ý',attention.map(o=>event(o,true)).join('')||'<p class="w-empty">Không có đơn thiếu vật tư hoặc sát hạn.</p>')}</div>
        ${panel('Tiến độ sản xuất theo công đoạn',`<div class="w-scroll"><table class="w-table"><thead><tr><th>Ngày giao</th><th>Ảnh</th><th>Lệnh · Sản phẩm</th><th>SL</th>${stages.map(([,label],i)=>`<th class="w-stage" style="--tone:${colors[i]}">${label}</th>`).join('')}</tr></thead><tbody>${matrix||'<tr><td colspan="16" class="w-empty">Chưa có đơn đặt làm theo bộ lọc này.</td></tr>'}</tbody></table></div>`,button('Làm mới','refresh'))}`;
    }
    root.addEventListener('change',e=>{if(e.target.dataset.filter){filters[e.target.dataset.filter]=e.target.value; draw();}});
    function workerBoard() {
        const cards=board.orders.flatMap(o=>o.lines.flatMap(l=>Object.entries(l.steps).map(([k,t])=>({o,l,k,t}))));
        const active=cards.filter(({l,t})=>t.done<l.m.qty);
        const render=({o,l,k,t})=>`<section class="w-panel w-pad">
            <div class="w-row"><b>${esc(o.ma)} · ${esc(l.job)}</b><span>Hẹn ${date(o.due)}</span></div>
            <div class="w-flex w-gap">${photo(l.m.image)}<div><b>${board.steps[k]} · ${esc(l.m.name)}</b><small>${dims(l.m)} · ${esc(board.colors[l.m.color])} ${esc(l.m.shade)}</small></div></div>
            ${bar(t.done,l.m.qty,'#12725b','Đã giao')}
            <div class="w-row">Đã nhận ${t.received} · Còn xử lý ${t.left} · Chờ nhận ${l.m.qty-t.received}</div>
            <div class="w-flex w-gap">${drawing(l)}${button('Chi tiết mẫu','detail',o.id)}</div></section>`;
        const empty=board.linked?'Chưa có việc đang chờ.':'Liên hệ quản trị viên để liên kết tài khoản với hồ sơ nhân viên.';
        root.innerHTML=`<div class="w-row"><h2>Việc của tôi · ${active.length}</h2>${button('Làm mới','refresh')}</div><div class="w-jobs">${active.map(render).join('')||`<p class="w-empty">${empty}</p>`}</div><details><summary>Đã hoàn thành (${cards.length-active.length})</summary><div class="w-jobs">${cards.filter(({l,t})=>t.done===l.m.qty).map(render).join('')}</div></details>`;
    }
    function tasks(id='') {
        if(board.role==='XUONG')return load().catch(error);
        const list=board.orders.flatMap(o=>o.lines.flatMap(l=>Object.entries(l.steps).filter(([,t])=>(!id||id==t.id)&&t.done<l.m.qty).map(([k,t])=>`<section class="w-panel w-pad"><div class="w-row"><b>${esc(t.name)} · ${board.steps[k]} · ${esc(l.m.name)}</b>${button(o.ma,'detail',o.id)}</div>${bar(t.done,l.m.qty)}<div class="w-row"><span>Nhận ${t.received} · Còn xử lý ${t.left} · Hạn ${date(o.due)}</span>${drawing(l)}</div></section>`)));
        show('Việc theo thợ',`${select('Nhân viên','employee',workerOptions(),id,'Tất cả thợ',false)}<div class="w-gap">${list.join('')||'<p class="w-empty">Chưa có việc đang chờ.</p>'}</div>`);
        $('[name=employee]').onchange=e=>tasks(e.target.value);
    }
    function inventory() {
        show('Kho phôi gỗ và sơn',`${stock?`<div class="w-flex">${button('Nhập phôi gỗ','receive','wood',true)}${button('Nhập sơn','receive','paint')}</div>`:''}<div class="w-note">Chỉ hiển thị lô đã có giá. Tồn khả dụng đã trừ phần đang giữ. Màu hoàn thiện: ${esc(Object.values(board.colors).join(', '))}.</div>`+['wood','paint'].map(type=>panel(type==='wood'?'Phôi gỗ · theo tấm':'Sơn · theo lít',table(['Lô','Vật tư','Quy cách','Đơn giá','Khả dụng'],board.lots.filter(l=>l.type===type).map(l=>`<tr><td>${esc(l.ma_lo)}</td><td>${esc(l.vat_tu_ten)}</td><td>${type==='wood'?`${+l.dai_mm} × ${+l.rong_mm} × ${+l.day_mm} mm`:'Lít'}</td><td>${money(l.don_gia)}</td><td>${fmt(l.kha_dung)}</td></tr>`).join('')))).join(''));
    }
    const dimensions=(prefix,m={},wood=false)=>['x','y','z'].map((a,i)=>num(['Dài','Rộng',wood?'Dày':'Cao'][i]+' (mm)',prefix?`${prefix}[${a}]`:a,m[a])).join('');
    function receive(type) {
        const wood=type==='wood';
        show(wood?'Nhập phôi gỗ':'Nhập sơn',`<input type="hidden" name="type" value="${type}"><div class="w-grid">${input(wood?'Tên loại gỗ':'Tên sơn và màu','name')}${wood?dimensions('',{},true):''}${num(wood?'Số phôi':'Số lít','qty','',wood?1:0.01,wood?1:0.01)}${num(wood?'Giá / phôi (đ)':'Giá / lít (đ)','price')}</div>`,'Nhập kho',d=>mutate('stock',d,false),inventory);
    }
    async function library() {
        catalog ??= await api('catalog');
        show('Thư viện mẫu',`<div class="w-flex"><input type="search" placeholder="Tên, mã, vật liệu…" aria-label="Tìm mẫu"><select aria-label="Nguồn mẫu"><option value="products">Sản phẩm (${catalog.products.length})</option><option value="suppliers">Giá vốn NCC (${catalog.suppliers.length})</option><option value="references">Chị Thơm · đối chiếu (${catalog.references.length})</option></select><span id="w-pages"></span></div><div class="w-note" hidden></div><div class="w-library"></div>`);
        const render=(page=0)=>{
            const source=$('select').value, product=source==='products', ref=source==='references', q=$('input').value.toLowerCase();
            $('.w-note').hidden=product;
            $('.w-note').textContent=ref?'Các ô từ hai bản Excel chỉ để đối chiếu. Giá sản xuất tính theo phôi và sơn đã chọn.':'Giá nhà cung cấp chỉ để đối chiếu. Kiểm tra đơn vị trong tệp gốc, nhất là bảng PDF.';
            const items=catalog[source].filter(p=>[p.ma,p.ten,p.nhom,p.ten_hang,p.ma_hang,p.ten_ncc,p.chat_lieu].join(' ').toLowerCase().includes(q)).sort((a,b)=>Number(!!b.photo)-Number(!!a.photo));
            $('.w-library').innerHTML=items.slice(page*30,page*30+30).map(p=>`<button type="button" data-act="${product?'pick':ref?'reference':'supplier'}" data-id="${esc(p.id)}">${product?photo(p.photo):''}${esc(p.ten||p.ten_hang)}<small>${esc(p.ma||p.ma_hang)} · ${esc(p.nhom||p.ten_ncc)}</small><small>${product?esc(p.mm?.join(' × ')||''):`${esc(p.quy_cach)} · ${esc(p.chat_lieu)}<br>${ref?esc(p.cells):(+p.gia_von>=10000?money(p.gia_von):'Cần đối chiếu')+' · '+esc(p.nguon_file)}`}</small></button>`).join('')||'Không có mẫu phù hợp.';
            $('#w-pages').innerHTML=`${page?button('Trước','prev'):''} ${page+1} / ${Math.ceil(items.length/30)||1} ${items.length>(page+1)*30?button('Tiếp','next'):''}`;
            $('#w-pages').onclick=e=>{if(e.target.dataset.act) render(page+(e.target.dataset.act==='prev'?-1:1));};
        };
        $('input').oninput=()=>render(); $('select').onchange=()=>render(); render();
    }
    function part(prefix,p={}) {
        const n=`${prefix}[pieces][${++sequence}]`;
        return `<div class="w-parts">${input('Chi tiết',`${n}[name]`,p.name)}${['x','y','z'].map((a,i)=>num(['Dài','Rộng','Dày'][i],`${n}[${a}]`,p[a],0.1,0.1)).join('')}${num('SL / SP',`${n}[n]`,p.n??1)}${button('Bỏ','remove')}</div>`;
    }
    function addLine(m={},edit=false) {
        const el=document.createElement('section'); el.className='w-panel w-pad w-line';
        const n=`lines[${++sequence}]`, field=k=>`${n}[${k}]`;
        const lot=(label,key)=>select(label,field(key),board.lots.filter(l=>l.type===key).map(l=>[l.id,lotLabel(l)]),m[key],'Chưa chọn lô',false);
        el.innerHTML=`<div class="w-row"><h3>Mẫu và quy cách khách chọn</h3>${edit?'':button('Bỏ mẫu','remove')}</div>
            <div class="w-grid"><label>Tìm mẫu<input type="search" placeholder="Tên hoặc mã sản phẩm"></label><label>Chọn mẫu<select name="${field('product')}"></select></label>${input('Tên sản phẩm',field('name'),m.name)}${num('Số lượng',field('qty'),m.qty??1)}</div>
            <div class="w-flex"><div class="w-picture"></div><span class="w-supplier"></span></div>
            <div class="w-grid">${dimensions(n,m)}${select('Màu hoàn thiện',field('color'),Object.entries(board.colors),m.color)}${input('Ghi chú màu',field('shade'),m.shade,'text','')}</div>
            <div class="w-grid">${input('Ảnh khách gửi',field('image'),'','file','accept="image/jpeg,image/png,image/webp"')}${input('Bản vẽ đã duyệt (PDF / ảnh)',field('drawing'),'','file','accept="application/pdf,image/jpeg,image/png,image/webp"')}</div>
            <div class="w-grid">${lot('Phôi gỗ và giá khách chọn','wood')}${lot('Loại sơn và đơn giá','paint')}</div>
            ${['wood','paint'].some(k=>!board.lots.some(l=>l.type===k))?'<div class="w-note">Chưa đủ bảng giá phôi và sơn. Bạn vẫn có thể lưu đơn. Sau khi kho nhập lô có giá, chọn “Cập nhật mẫu” để bổ sung vật tư và tính dự toán.</div>':''}
            <div class="w-row"><b>Cấu tạo mỗi sản phẩm · mm</b>${button('+ Chi tiết','part')}</div><small>Có thể bổ sung trước khi duyệt. Sơn tính trên diện tích 6 mặt của từng chi tiết.</small>
            <div class="w-components"></div><div class="w-grid">${num('Đường cưa (mm)',field('kerf'),m.kerf,0,0.1,false)}${num('Độ phủ (m²/lít/lớp)',field('coverage'),m.coverage,0.01,0.01,false)}${num('Số lớp',field('coats'),m.coats,1,1,false)}${num('Hao hụt sơn (%)',field('loss'),m.loss,0,0.1,false)}</div><div class="w-output"></div>`;
        $('#w-lines').append(el);
        const get=k=>el.querySelector(`[name="${field(k)}"]`), picker=get('product');
        function search(q='') {
            const list=catalog.products.filter(p=>`${p.ma} ${p.ten}`.toLowerCase().includes(q.toLowerCase())||p.id==m.product);
            picker.innerHTML=opts([['','Mẫu riêng / nhà cung cấp'],...list.map(p=>[p.id,`${p.ten} · ${p.ma}`])],m.product);
        }
        function fill(p,initial=false) {
            const template=p?.template;
            if(!initial) {
                get('name').value=p?.ten||'';
                ['x','y','z'].forEach((a,i)=>get(a).value=p?.mm?.[i]??template?.[a]??'');
                ['kerf','coverage','coats','loss'].forEach(k=>get(k).value=template?.[k]??'');
                $('.w-supplier',el).innerHTML='';
            }
            const parts=initial&&m.pieces?m.pieces:template?.pieces||[];
            $('.w-components',el).innerHTML=parts.map(piece=>part(n,piece)).join('');
            $('.w-picture',el).innerHTML=photo((initial&&m.image)||p?.photo)+(template?`<small>Mẫu đã duyệt trước đây: ${dims(template)}. Kiểm tra cấu tạo khi đổi kích thước.</small>`:'');
        }
        search(); fill(catalog.products.find(p=>p.id==m.product),true);
        if(m.supplier||m.reference) {
            const key=m.reference?'reference':'supplier',s=catalog[key+'s'].find(s=>s.id==m[key]);
            $('.w-supplier',el).innerHTML=`<input type="hidden" name="${field(key)}" value="${esc(m[key])}">${esc(s?.ten_ncc)} · ${esc(s?.quy_cach)} · ${esc(s?.chat_lieu)}`;
        }
        $('input[type=search]',el).oninput=e=>{const current=picker.value;search(e.target.value);if(current&&!Array.from(picker.options).some(o=>o.value===current)) fill(null);picker.value=current||'';};
        picker.onchange=()=>fill(catalog.products.find(p=>p.id==picker.value));
        $('[data-act=part]',el).onclick=()=>$('.w-components',el).insertAdjacentHTML('beforeend',part(n));
        el.oninput=()=>$('.w-output',el).replaceChildren();
    }
    function orderData() {
        const data=new FormData($('form')), clean=new FormData(), indexes=new Map();
        for(const [key,value] of data) {
            if(value instanceof File&&!value.name) continue;
            clean.append(key.replace(/^lines\[(\d+)\]/,(_,i)=>{if(!indexes.has(i))indexes.set(i,indexes.size);return `lines[${indexes.get(i)}]`;}),value);
        }
        if(!indexes.size) throw Error('Cần ít nhất một mẫu.');
        return clean;
    }
    function estimated(e,warnings) {
        const cost=e.woodCost!=null&&e.paintCost!=null
            ? `Tiền gỗ × 1,5: <b>${money(e.woodCost)}</b> · Tiền sơn: <b>${money(e.paintCost)}</b>`
            : 'Chưa tính giá. Cần chọn đủ phôi, sơn có giá và hoàn tất định mức.';
        return `<div class="w-note">Gỗ: <b>${fmt(e.used)} phôi</b> (${fmt(e.volume)} m³) · Cần ${fmt(e.boards)} phôi nguyên · Dư và hao hụt ${fmt(e.offcut)}<br>Sơn: ${fmt(e.area)} m² · ${fmt(e.litres)} lít<br>${cost}${warnings.length?`<div class="w-warn">${esc(warnings.join(' · '))}</div>`:''}</div>`;
    }
    async function create(m={},line=null,order=null) {
        catalog ??= await api('catalog');
        const customer=`<section class="w-panel w-pad w-grid">${select('Khách hàng','customer',catalog.customers.map(c=>[c.id,`${c.ten} ${c.dien_thoai||''}`]),'','Khách mới',false)}${input('Tên khách mới','new_customer')}${input('Điện thoại','phone','','tel','')}${input('Hẹn giao','due','','date')}</section>`;
        show(line?'Cập nhật mẫu và cấu tạo':'Tạo đơn hàng',`${line?'':customer}<div id="w-lines" class="w-gap"></div><div class="w-flex w-gap">${line?'':button('+ Thêm mẫu','add')}${button('Tính dự toán','estimate')}</div>`,line?'Cập nhật':'Lưu đơn',()=>mutate(line?`lines/${line.id}/edit`:'orders',orderData(),!!line),line?()=>detail(order.id):null);
        if(!line) $('[name=customer]').onchange=e=>{for(const key of ['new_customer','phone']){const f=$(`[name=${key}]`); f.disabled=!!e.target.value;f.parentElement.hidden=f.disabled;}};
        addLine(m,!!line);
    }
    const drawing=l=>l.m.drawing?`<a class="w-link" target="_blank" rel="noopener" href="${esc(l.m.drawing)}">Xem bản vẽ</a>`:'<small>Thiếu bản vẽ</small>';
    function stageTable(l) {
        return table(['Bước','Thợ giao','Đã nhận','Đã giao','Còn tại bước','Tiến độ',''],Object.entries(l.steps).map(([k,t])=>{
            const i=Object.keys(board.steps).indexOf(k);
            return `<tr><td>${i<6?'05':'06'} · ${board.steps[k]}</td><td>${esc(t.name)}</td><td>${t.received}</td><td>${t.done}</td><td>${t.left}</td><td>${bar(t.done,l.m.qty,colors[i])}</td><td>${sale&&t.left?button('Bàn giao','pass',`${l.id}:${k}`,true):''}</td></tr>`;
        }).join('')+`<tr><td>QC</td><td>Kiểm tra</td><td>${l.dat+l.qc}</td><td>${l.dat}</td><td>${l.qc}</td><td>${bar(l.dat,l.m.qty)}</td><td>${sale&&l.qc?button('Kiểm tra','qc',l.id,true):''}</td></tr>`);
    }
    function history(l) {
        if(!l.history?.length) return '';
        return `<details class="w-gap"><summary>Lịch sử bàn giao (${l.history.length}) · Gỗ ${fmt(l.actual.go)} phôi · Sơn ${fmt(l.actual.son)} lít</summary>${table(['Thời điểm','Công đoạn','Người giao','Người nhận','SL','Giờ','Phôi','Lít','Người ghi','Ghi chú'],l.history.map(h=>`<tr><td>${esc(h.created_at)}</td><td>${board.steps[h.buoc]|| (h.buoc==='tra'?'Trả sửa':'QC')}</td><td>${esc(h.nguoi_giao)}</td><td>${esc(h.nguoi_nhan)}</td><td>${h.so_luong}</td><td>${fmt(h.gio)}</td><td>${fmt(h.go)}</td><td>${fmt(h.son)}</td><td>${esc(h.recorder)}</td><td>${esc(h.ghi_chu)}</td></tr>`).join(''))}</details>`;
    }
    function detail(id) {
        const o=board.orders.find(o=>o.id==id); if(!o)return;
        const actions=ready(o)?[o.lines[0].price?button('Bảng giá','price',id,true):'',o.slip?button('Phiếu giao hàng','slip',id):sale&&o.status==='CHO_GIAO'?button('Lập phiếu giao','slip',id,true):''].join(''):'';
        const lines=o.lines.map(l=>{
            const m=l.m,e=l.estimate;
            const missing=Object.keys(l.shortfall||{}).length>0;
            const buttons=[drawing(l),!l.job&&sale?button('Cập nhật mẫu','edit',l.id):'',!l.job&&manage?button('Duyệt và phân công','approve',l.id,true):'',l.job&&!l.issued&&stock?button('Xác nhận xuất kho','issue',l.id,true):'',missing&&stock?button('Xuất bổ sung','supplement',l.id,true):'',!missing&&l.dat===m.qty&&stock&&!l.returned?button('Đối chiếu kho','return',l.id):''].join('');
            return `<section class="w-panel w-pad"><div class="w-row"><div class="w-flex">${m.image?`<a target="_blank" rel="noopener" href="${esc(m.image)}">${photo(m.image)}</a>`:''}<div><h3>${esc(m.name)} × ${m.qty}</h3>${dims(m)} · ${esc(board.colors[m.color])} ${esc(m.shade)}<small>${esc(l.job||'Chờ duyệt kỹ thuật')} ${l.issued?'· Đã xuất kho':l.job?'· Đang giữ vật tư':''} ${l.returned?'· Đã đối chiếu kho':''}</small></div></div><div class="w-flex">${buttons}</div></div>
            ${m.source?`<small>Nguồn mẫu: ${esc(m.source)}</small>`:''}
            ${e?`<div class="w-gap">Tại thời điểm dự toán:<br>${esc(e.wood?lotLabel(e.wood):'Chưa chọn phôi')}<br>${esc(e.paint?lotLabel(e.paint):'Chưa chọn sơn')}</div>${estimated(e,l.warnings)}`:''}
            <details><summary>Cấu tạo · ${m.pieces.length} chi tiết</summary>${table(['Tên chi tiết','Dài × rộng × dày','SL / SP'],m.pieces.map(p=>`<tr><td>${esc(p.name)}</td><td>${dims(p)}</td><td>${fmt(p.n)}</td></tr>`).join(''))}</details>
            ${l.issued&&e?`<p>Đã cấp: ${fmt(e.boards+(l.extra.wood||0))} phôi · ${fmt(e.litres+(l.extra.paint||0))} lít. Thực dùng: ${fmt(l.actual.go)} phôi · ${fmt(l.actual.son)} lít.</p>`:''}
            ${l.job?stageTable(l):''}${history(l)}</section>`;
        }).join('');
        show([o.ma,o.customer].filter(Boolean).join(' · '),`<div class="w-row w-pad"><b>Hẹn ${date(o.due)} · ${delivered(o)?'Đã giao':ready(o)?'Đã hoàn thành':'Đang xử lý'} ${+o.total?`· ${money(o.total)}`:''}</b><div class="w-flex">${actions}</div></div>${lines}`);
    }
    function processLine(action,id) {
        const [lineId,step]=id.split(':'),o=board.orders.find(o=>o.lines.some(l=>l.id==lineId)),l=o.lines.find(l=>l.id==lineId),e=l.estimate;
        const previous=()=>detail(o.id);
        const form=(title,html,label)=>show(`${title} · ${l.m.name}`,html,label,d=>{
            if(['pass','qc'].includes(action))d.set('events',l.history.length);
            return mutate(`lines/${lineId}/${action}`,d);
        },previous);
        if(action==='edit')return create(l.m,l,o);
        if(action==='approve') {
            if(l.warnings.length||!l.m.drawing) throw Error([...l.warnings,...(!l.m.drawing?['Bổ sung bản vẽ đã duyệt.']:[])].join(' '));
            form('Duyệt kỹ thuật',`${drawing(l)}${estimated(e,[])}${[0,6].map((start,i)=>`<h3>${i?'06 · Hoàn thiện':'05 · Gia công sản xuất'}</h3><div class="w-grid">${Object.entries(board.steps).slice(start,i?10:6).map(([k,name])=>{const optional=['dem','phu_kien'].includes(k);return select(name,`workers[${k}]`,workerOptions(),'',optional?'Không cần':'Chọn thợ',!optional);}).join('')}</div>`).join('')}<h3>Đơn giá theo nhóm (đ/giờ)</h3><div class="w-grid">${Object.entries(groups).map(([key,label])=>num(label,`rates[${key}]`)).join('')}</div><label><input type="checkbox" required name="confirm">Đã đối chiếu bản vẽ, cấu tạo, định mức và quy cách phôi.</label>`,'Duyệt và giữ kho');
        }
        if(action==='issue')form('Xác nhận xuất kho',`<p>${esc(e.wood.ma_lo)} · ${fmt(e.boards)} phôi nguyên</p><p>${esc(e.paint.ma_lo)} · ${fmt(e.litres)} lít</p><div class="w-note">Kho xuất phần còn giữ của hai lô cho lệnh ${esc(l.job)}.</div>`,'Xuất kho');
        if(action==='supplement') {
            const rows=Object.entries(l.shortfall).map(([key,qty])=>`<p>${esc(e[key].ma_lo)} · ${esc(e[key].vat_tu_ten)}: <b>${fmt(qty)} ${key==='wood'?'phôi nguyên':'lít'}</b><input type="hidden" name="extra[${key}]" value="${qty}"></p>`);
            form('Xuất bổ sung',rows.join('')+'<div class="w-note">Chỉ cấp phần thiếu của lô đã duyệt, giữ nguyên dự toán ban đầu.</div>','Xác nhận xuất bổ sung');
        }
        if(action==='pass') {
            const t=l.steps[step];
            form(board.steps[step],`<div class="w-note">Thợ ${esc(t.name)} · Đã nhận ${t.received} · Đã giao ${t.done} · Còn ${t.left}. Chỉ nhập lượng dùng thêm của đợt này.</div><input type="hidden" name="step" value="${step}"><div class="w-grid">${num('Sản lượng bàn giao','qty',t.left)}${num('Giờ thực làm','hours','',0.01,0.01)}${num('Phôi thực dùng','wood',0,0,0.00001)}${num('Lít sơn thực dùng','paint',0,0,0.001)}</div>${input('Ghi chú','note','','text','')}`,'Ghi bàn giao');
            $('[name=qty]').max=t.left;
        }
        if(action==='qc') {
            form('Kiểm tra chất lượng',`<div class="w-grid">${num('Số lượng','qty',l.qc)}${select('Kết quả','result',[['DAT','Đạt'],['KHONG_DAT','Trả sửa']])}${input('Lý do trả sửa','note','','text','')}</div>`,'Ghi kết quả');
            $('[name=qty]').max=l.qc;
        }
        if(action==='return') {
            form('Đối chiếu kho',`<div class="w-note">Đã cấp theo dự toán ${fmt(e.boards)} phôi và ${fmt(e.litres)} lít. Thợ báo ${fmt(l.actual.go)} phôi và ${fmt(l.actual.son)} lít. Kho xác nhận sơn dư trả lô cũ và đo từng quy cách gỗ còn dùng được. Nếu dùng vượt, xuất bổ sung theo lệnh trước.</div>${button('Thêm phôi dư','offcut')}<div id="w-left"></div>${input('Biên bản đối chiếu, hao hụt','note')}`,'Xác nhận và nhập dư');
            $('[data-act=offcut]').onclick=()=>{const n=`offcuts[${++sequence}]`;$('#w-left').insertAdjacentHTML('beforeend',`<div class="w-grid w-cut">${dimensions(n,{},true)}${num('SL',`${n}[qty]`,1)}${button('Bỏ','remove')}</div>`);};
        }
    }
    function price(o) {
        const editable=sale&&!+o.total;
        const cards=o.lines.map(l=>{
            const p=l.price,e=l.estimate,a=l.actual,n=`prices[${l.id}]`;
            const rows=[['Gỗ (phôi)',fmt(e.used),fmt(a.go),`${money(e.wood.don_gia)} × 1,5`,p.wood],['Sơn (lít)',fmt(e.litres),fmt(a.son),money(e.paint.don_gia),p.paint],...Object.entries(groups).map(([k,name])=>[`Công ${name} (giờ)`,'—',fmt(a.hours[k]||0),money(l.rates[k]),p.labor[k]])];
            return panel(`${esc(l.m.name)} · ${l.m.qty} sản phẩm`,table(['Khoản mục','Dự toán','Thực dùng','Đơn giá','Thành tiền'],rows.map(([name,plan,used,rate,total])=>`<tr><td>${name}</td><td>${plan}</td><td>${used}</td><td>${rate}</td><td>${money(total)}</td></tr>`).join(''))+`<div class="w-pad" data-price="${l.id}">${editable?`<div class="w-grid">${num('Vận chuyển cả dòng (đ)',`${n}[transport]`,0,0)}${num('Chi khác cả dòng (đ)',`${n}[other]`,0,0)}${num('Sale chốt / sản phẩm (đ)',`${n}[unit]`)}</div>`:`<p>Vận chuyển ${money(p.transport||0)} · Chi khác ${money(p.other||0)} · Sale chốt / sản phẩm: ${money(p.final)}</p>`}<b class="w-price"></b></div>`);
        });
        show(`Bảng giá · ${o.ma}`,cards.join('')+'<div class="w-note w-price" id="w-sum"></div>',editable?'Chốt giá bán':'',d=>mutate(`orders/${o.id}/price`,d),()=>detail(o.id));
        function calc() {
            let total=0,final=0;
            for(const l of o.lines) {
                const box=$(`[data-price="${l.id}"]`), [transport,other,unit]=Array.from(box.querySelectorAll('input'),i=>Number(i.value));
                const cost=l.price.total+(transport||0)+(other||0);
                total+=cost; final+=(unit||l.price.final||0)*l.m.qty;
                $('.w-price',box).textContent=`Dự kiến ${money(cost)} · ${money(Math.round(cost/l.m.qty))} / sản phẩm`;
            }
            $('#w-sum').textContent=`Dự kiến cả đơn: ${money(total)} · Giá bán cả đơn: ${final?money(final):'Chưa chốt'}`;
        }
        $('form').oninput=calc;calc();
    }
    function slip(o) {
        const s=o.slip;
        const content=s?`<div class="w-slip"><b>Là Mộc · ${esc(s.ma)}</b><h2>Phiếu giao hàng</h2><p>Đơn ${esc(o.ma)} · ${date(s.ngay_giao)} · ${esc(board.methods[s.hinh_thuc])}</p><p>Khách: ${esc(o.customer)} · Người nhận: ${esc(s.nguoi_nhan)}</p><p>${esc(s.ghi_chu)}</p>${table(['Sản phẩm','Kích thước','Màu','SL'],o.lines.map(l=>`<tr><td>${esc(l.m.name)}</td><td>${dims(l.m)}</td><td>${esc(board.colors[l.m.color])} ${esc(l.m.shade)}</td><td>${l.dat}</td></tr>`).join(''))}<div class="w-row w-gap"><b>Người giao: ${esc(board.workers.find(w=>w.id==s.nguoi_giao_id)?.ten)}</b><b>Người nhận</b></div></div><div class="w-no-print w-row">${button('In phiếu','print')}${sale&&!delivered(o)?'<label><input type="checkbox" required name="confirm">Đã giao đủ cho khách</label>':''}</div>`:
            `<div class="w-grid">${input('Ngày giao','date',o.due,'date')}${select('Hình thức','method',Object.entries(board.methods))}${select('Nhân viên giao','worker',workerOptions(),'','Không áp dụng',false)}${input('Người nhận','recipient',o.customer)}</div>${input('Địa chỉ / ghi chú','note','','text','')}`;
        show(s?'Phiếu giao hàng':'Lập phiếu giao hàng',content,!s?'Lập phiếu':sale&&!delivered(o)?'Xác nhận giao hàng':'',d=>mutate(`orders/${o.id}/${s?'deliver':'slip'}`,d),()=>detail(o.id));
    }
    async function click(e) {
        const target=e.target.closest('[data-act]'); if(!target)return;
        const {act,id}=target.dataset;
        try {
            if(modal.open) $('.w-error').textContent='';
            switch(act) {
                case 'close': return modal.close();
                case 'back': return back();
                case 'tasks': return tasks();
                case 'stock': return inventory();
                case 'receive': return receive(id);
                case 'catalog': return await library();
                case 'new': return await create();
                case 'add': return addLine();
                case 'pick': {
                    const p=catalog.products.find(x=>x.id==id),[x,y,z]=p.mm||[];
                    return await create({...p.template,product:id,name:p.ten,x:x??p.template?.x,y:y??p.template?.y,z:z??p.template?.z});
                }
                case 'reference':case 'supplier': {
                    const item=catalog[act+'s'].find(x=>x.id==id);
                    const mm=item.quy_cach?.match(/^\s*(\d+)\s*[*x×]\s*(\d+)\s*[*x×]\s*(\d+)\s*cm\s*$/i)?.slice(1).map(x=>10*x);
                    return await create({[act]:id,name:item.ten_hang,x:mm?.[0],y:mm?.[1],z:mm?.[2]});
                }
                case 'remove':return target.closest('.w-line,.w-parts,.w-cut').remove();
                case 'estimate': {
                    const result=await api('estimate',orderData());
                    modal.querySelectorAll('.w-output').forEach((box,i)=>box.innerHTML=estimated(result[i].estimate,result[i].warnings));
                    $('.w-output').scrollIntoView({block:'nearest'});return;
                }
                case 'refresh':return await load();
                case 'detail':return detail(id);
                case 'approve':case 'edit':case 'issue':case 'supplement':case 'return':case 'pass':case 'qc':return await processLine(act,id);
                case 'price':return price(board.orders.find(o=>o.id==id));
                case 'slip':return slip(board.orders.find(o=>o.id==id));
                case 'print':return window.print();
            }
        } catch(e){error(e);}
    }
    modal.addEventListener('click',click);root.addEventListener('click',click);
    async function navigate() {
        const hash=location.hash.slice(1);
        if(!hash||!board)return;
        historyReplace();
        if(hash==='tao-don'&&sale)await create();
        if(hash==='mau'&&sale)await library();
        if(hash==='kho'&&board.role!=='XUONG')inventory();
        if(hash==='viec')tasks();
        if(hash.startsWith('don-'))detail(hash.slice(4));
    }
    function historyReplace(){window.history.replaceState(null,'',location.pathname+location.search);}
    window.addEventListener('hashchange',()=>navigate().catch(error));
    load().then(navigate).catch(error);
})();
