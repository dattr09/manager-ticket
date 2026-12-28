'use strict';
(() => {
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const store = {
    get(key) { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* bộ nhớ đầy hoặc bị chặn */ } },
    del(key) { try { localStorage.removeItem(key); } catch { /* bỏ qua */ } },
  };

  // ---- Tệp CSS tải hụt vì mạng chập chờn: tải lại một lần thay vì để trang mất giao diện ----
  const styled = (link) => { try { return link.sheet.cssRules.length > 0; } catch { return false; } };
  $$('link[rel=stylesheet]').filter((link) => !styled(link)).forEach((link) => {
    const again = link.cloneNode();
    again.href = link.href + '&retry=1';
    again.addEventListener('load', () => link.remove());
    link.after(again);
  });

  // ---- Thu gọn menu, nhớ cho lần sau ----
  $('#fold')?.addEventListener('click', (e) => {
    const mini = $('.shell').classList.toggle('mini');
    e.currentTarget.setAttribute('aria-expanded', String(!mini));
    document.cookie = `menu=${mini ? 'mini' : 'full'}; path=/; max-age=31536000; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`;
  });

  // ---- Thêm yêu cầu: mỗi ý một hàng ----
  const lines = $('#lines');
  if (lines) {
    const form = lines.closest('form');
    const add = $('#add-line');
    const rows = () => $$('[data-row]', lines);
    const refresh = () => {
      const all = rows();
      all.forEach((row, i) => {
        $$('[name]', row).forEach((el) => { el.name = el.name.replace(/^items\[\d+\]/, `items[${i}]`); });
        $('[data-remove-row]', row).hidden = all.length === 1;
      });
      add.disabled = all.length >= Number(lines.dataset.max);
    };
    const showPicked = (input) => {
      const box = $('[data-picked]', input.closest('[data-row]'));
      $$('img', box).forEach((img) => URL.revokeObjectURL(img.src));
      box.replaceChildren(...[...input.files].map((file) => {
        if (!file.type.startsWith('image/')) { const name = document.createElement('span'); name.textContent = file.name; return name; }
        const img = document.createElement('img');
        img.src = URL.createObjectURL(file); img.alt = img.title = file.name;
        return img;
      }));
      if (!input.files.length) return;
      const drop = document.createElement('button');
      drop.type = 'button'; drop.className = 'btn btn-sm btn-link p-0'; drop.textContent = 'Bỏ tệp';
      drop.addEventListener('click', () => { input.value = ''; showPicked(input); });
      box.append(drop);
    };
    const addRow = () => {
      const last = rows().at(-1);
      const row = last.cloneNode(true);
      $$('textarea, input', row).forEach((el) => { el.value = ''; });
      $('[data-picked]', row).replaceChildren();
      // Ý sau thường cùng deadline, mảng và người làm với ý trước.
      $$('select, input[type=date]', last).forEach((el, i) => { $$('select, input[type=date]', row)[i].value = el.value; });
      last.after(row);
      refresh();
      return row;
    };
    add.addEventListener('click', () => $('textarea', addRow()).focus());
    lines.addEventListener('click', (e) => {
      const row = e.target.closest('[data-remove-row]')?.closest('[data-row]');
      if (!row) return;
      row.remove(); refresh();
      form.dispatchEvent(new Event('input', { bubbles: true }));
    });
    lines.addEventListener('change', (e) => { if (e.target.type === 'file') showPicked(e.target); });
    form.addEventListener('draft:drop', () => { rows().slice(1).forEach((row) => row.remove()); refresh(); });
    // Bản nháp có mấy ý thì mở sẵn bấy nhiêu hàng, phần khôi phục bên dưới sẽ điền chữ vào.
    const drafted = Object.keys(store.get('draft:' + form.dataset.draft) ?? {}).map((name) => Number(name.match(/^items\[(\d+)\]/)?.[1] ?? 0));
    for (let i = Math.min(Math.max(0, ...drafted), Number(lines.dataset.max) - 1); i > 0; i--) addRow();
  }

  // ---- Ảnh đính kèm mở ngay trên trang ----
  let viewer;
  const zoom = (links, at) => {
    if (!viewer) {
      viewer = document.createElement('dialog');
      viewer.className = 'viewer';
      viewer.setAttribute('aria-label', 'Xem ảnh');
      viewer.innerHTML = '<div class="viewer-bar"><span class="wrap"></span><a target="_blank">Mở ảnh gốc</a><button type="button" data-close>Đóng</button></div><button type="button" class="viewer-step" data-step="-1" aria-label="Ảnh trước">‹</button><img alt=""><button type="button" class="viewer-step" data-step="1" aria-label="Ảnh sau">›</button>';
      viewer.addEventListener('click', (e) => {
        const step = e.target.dataset.step;
        if (step) viewer.go(Number(step)); else if (e.target === viewer || 'close' in e.target.dataset) viewer.close();
      });
      viewer.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') viewer.go(-1); if (e.key === 'ArrowRight') viewer.go(1); });
      viewer.addEventListener('close', () => { $('img', viewer).removeAttribute('src'); });
      document.body.append(viewer);
    }
    viewer.go = (step) => {
      at = (at + step + links.length) % links.length;
      const name = links[at].dataset.zoom;
      $('img', viewer).src = links[at].href; $('img', viewer).alt = name;
      $('a', viewer).href = links[at].href;
      $('span', viewer).textContent = links.length > 1 ? `${at + 1}/${links.length} · ${name}` : name;
      $$('[data-step]', viewer).forEach((b) => { b.hidden = links.length < 2; });
    };
    viewer.go(0);
    viewer.showModal();
  };
  document.addEventListener('click', (e) => {
    const link = e.target.closest?.('a[data-zoom]');
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    const links = $$('a[data-zoom]', link.closest('[data-gallery]') ?? document);
    zoom(links, links.indexOf(link));
  });

  // ---- Bản nháp: giữ chữ đã gõ khi chuyển màn hình hoặc mất kết nối ----
  const draftFields = (form) => $$('textarea[name], input[type=text][name], input[type=date][name]', form).filter((el) => !el.dataset.noDraft);
  $$('form[data-draft]').forEach((form) => {
    const key = 'draft:' + form.dataset.draft;
    const saved = store.get(key);
    if (saved) {
      let restored = false;
      draftFields(form).forEach((el) => {
        if (saved[el.name] !== undefined && saved[el.name] !== el.value) { el.value = saved[el.name]; restored = true; }
      });
      if (restored) {
        const bar = document.createElement('div');
        bar.className = 'alert alert-info py-2 d-flex justify-content-between align-items-center';
        bar.innerHTML = '<span>Đã khôi phục bản nháp chưa gửi.</span>';
        const drop = document.createElement('button');
        drop.type = 'button'; drop.className = 'btn btn-sm btn-outline-secondary'; drop.textContent = 'Bỏ bản nháp';
        drop.addEventListener('click', () => { store.del(key); draftFields(form).forEach((el) => { el.value = el.defaultValue; }); form.dispatchEvent(new Event('draft:drop')); bar.remove(); });
        bar.append(drop);
        ($('.modal-body', form) || form).prepend(bar);
      }
    }
    let timer;
    form.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => {
        const data = {};
        draftFields(form).forEach((el) => { if (el.value !== el.defaultValue) data[el.name] = el.value; });
        Object.keys(data).length ? store.set(key, data) : store.del(key);
      }, 300);
    });
  });
  $$('form[data-logout]').forEach((form) => form.addEventListener('submit', () => {
    try { Object.keys(localStorage).filter((k) => k.startsWith('draft:')).forEach((k) => localStorage.removeItem(k)); } catch { /* bỏ qua */ }
  }));

  // ---- Gửi biểu mẫu không tải lại trang, giữ nội dung và tệp khi có lỗi ----
  const showErrors = (form, title, lines = []) => {
    let box = $('.form-errors', form);
    if (!box) {
      box = document.createElement('div');
      box.className = 'form-errors alert alert-danger';
      box.setAttribute('role', 'alert');
      box.tabIndex = -1;
      ($('.modal-body', form) || form).prepend(box);
    }
    box.textContent = [title, ...lines.map((l) => '• ' + l)].join('\n');
    box.focus();
    box.scrollIntoView({ block: 'nearest' });
  };
  const submit = (form, button) => {
    // PHP lặng lẽ bỏ tệp thứ 21 trở đi nên phải chặn trước khi gửi.
    const files = $$('input[type=file]', form).flatMap((el) => [...el.files]);
    if (files.length > 20 || files.reduce((sum, f) => sum + f.size, 0) > 50 * 1048576) {
      showErrors(form, 'Mỗi lần lưu tối đa 20 tệp và 50 MB. Hãy bỏ bớt tệp, lưu xong thì thêm tiếp ở trang của ý.');
      return;
    }
    const data = new FormData(form, button || undefined);
    const buttons = $$('button[type=submit], button:not([type])', form);
    const label = button?.textContent;
    buttons.forEach((b) => { b.disabled = true; });
    $('.form-errors', form)?.remove();
    const xhr = new XMLHttpRequest();
    xhr.open('POST', form.action);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Form', '1');
    if (button) button.textContent = 'Đang lưu…';
    if (files.length && button) xhr.upload.addEventListener('progress', (e) => { if (e.lengthComputable) button.textContent = `Đang tải ${Math.round(e.loaded * 100 / e.total)}%`; });
    const release = () => { buttons.forEach((b) => { b.disabled = false; }); if (button) button.textContent = label; };
    xhr.addEventListener('load', () => {
      let body = {};
      try { body = JSON.parse(xhr.responseText); } catch { /* trang lỗi HTML */ }
      if (xhr.status >= 200 && xhr.status < 300 && body.redirect) {
        if (form.dataset.draft) store.del('draft:' + form.dataset.draft);
        const target = new URL(body.redirect, location.href);
        if (target.href.split('#')[0] === location.href.split('#')[0]) location.reload(); else location.assign(target);
        return;
      }
      release();
      if (xhr.status === 419 || xhr.status === 401) return showErrors(form, 'Phiên đăng nhập đã hết hạn. Nội dung được giữ làm bản nháp, hãy tải lại trang và đăng nhập.');
      if (xhr.status === 413) return showErrors(form, 'Tệp vượt giới hạn của máy chủ. Tối đa 5 tệp, mỗi tệp 10 MB.');
      if (xhr.status === 429) return showErrors(form, 'Bạn thao tác quá nhanh. Hãy chờ một phút rồi thử lại.');
      if (body.errors) return showErrors(form, 'Cần sửa trước khi lưu:', Object.values(body.errors).flat());
      const conflict = xhr.status === 409 ? ['Tải lại trang để xem bản mới nhất. Nội dung bạn gõ được giữ làm bản nháp.'] : [];
      showErrors(form, body.message || 'Chưa lưu được. Hãy thử lại sau ít phút.', [...(body.details || []), ...conflict]);
    });
    xhr.addEventListener('error', () => { release(); showErrors(form, 'Mất kết nối. Bấm lại để gửi tiếp, hệ thống không tạo trùng.'); });
    xhr.send(data);
  };
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) { e.preventDefault(); return; }
    if (!form.matches('form[data-ajax]')) return;
    e.preventDefault();
    submit(form, e.submitter);
  });

  // ---- Dán ảnh vào vùng soạn có ô tệp ----
  document.addEventListener('paste', (e) => {
    const form = e.target.closest?.('form');
    const input = form && $('input[type=file][multiple]', e.target.closest('[data-row]') ?? form);
    const images = [...(e.clipboardData?.files ?? [])].filter((f) => f.type.startsWith('image/'));
    if (!input || !images.length) return;
    const dt = new DataTransfer();
    [...input.files].forEach((f) => dt.items.add(f));
    images.forEach((f, i) => dt.items.add(new File([f], `anh-dan-${Date.now()}-${i}.${f.type.split('/')[1].replace('jpeg', 'jpg')}`, { type: f.type })));
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });

  // ---- Chọn là lưu hoặc lọc ngay ----
  $$('select[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.requestSubmit()));

  // ---- Sao chép ----
  $$('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
    const source = $(button.dataset.copy);
    const text = source.value ?? source.textContent;
    const label = button.dataset.label ??= button.textContent;
    let ok = false;
    try { await navigator.clipboard.writeText(text); ok = true; } catch {
      // Trang chạy HTTP không có clipboard API: chọn sẵn chữ rồi dùng lệnh cũ.
      const selection = window.getSelection();
      if (source.select) source.select(); else { const range = document.createRange(); range.selectNodeContents(source); selection.removeAllRanges(); selection.addRange(range); }
      ok = document.execCommand('copy');
    }
    button.textContent = ok ? 'Đã sao chép' : 'Hãy nhấn Ctrl+C';
    setTimeout(() => { button.textContent = label; }, 2000);
  }));

  // ---- Tin gửi dev: soạn lại khi đổi lựa chọn ----
  const report = $('#report-form');
  if (report) {
    const out = $('#report-text');
    const buttons = $$('.sticky button', report);
    let turn = 0;
    report.addEventListener('change', async (e) => {
      if (e.target.name !== 'ids[]') return;
      const mine = ++turn;
      buttons.forEach((b) => { b.disabled = true; });
      try {
        const r = await fetch(report.dataset.textUrl, { method: 'POST', body: new FormData(report), headers: { Accept: 'application/json' } });
        if (!r.ok) throw new Error();
        const { text } = await r.json();
        if (mine === turn) out.value = text;
      } catch { if (mine === turn) showErrors(report, 'Chưa soạn lại được tin. Hãy tải lại trang.'); }
      if (mine === turn) buttons.forEach((b) => { b.disabled = false; });
    });
  }

  // ---- Tài khoản truy cập: chỉ tải về khi bấm xem ----
  $$('form[data-reveal]').forEach((form) => form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const box = $(form.dataset.reveal);
    const button = $('button', form);
    if (!box.hidden) { box.hidden = true; $('pre', box).textContent = ''; button.textContent = 'Hiện tài khoản'; return; }
    try {
      const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
      if (r.status === 403 || r.status === 419) { location.reload(); return; }
      if (!r.ok) throw new Error();
      $('pre', box).textContent = (await r.json()).accounts;
      box.hidden = false; button.textContent = 'Ẩn tài khoản';
    } catch { button.textContent = 'Chưa tải được, bấm lại'; }
  }));

  // ---- Thêm yêu cầu: nhận ra khách từ link hoặc tên, rồi lấy dev của khách ----
  const pick = $('#customer-pick');
  if (pick) {
    const form = pick.closest('form');
    const input = form.elements.customer;
    const nameInput = form.elements.customer_name;
    const found = $('#customer-found');
    const fresh = $('#customer-new');
    let last = null;
    let turn = 0;
    const allDevs = JSON.parse(pick.dataset.devs);
    let autoDev = '';
    const setDevs = (devs) => {
      const groups = { 'Dev của khách': devs, 'Dev khác': allDevs.filter((name) => !devs.includes(name)) };
      $$('select[data-people]', form).forEach((people) => {
        const keep = people.value;
        $$('optgroup', people).filter((g) => g.label in groups).forEach((g) => g.remove());
        Object.entries(groups).filter(([, names]) => names.length).reverse().forEach(([label, names]) => {
          const group = document.createElement('optgroup');
          group.label = label;
          group.append(...names.map((name) => new Option(name, name)));
          people.options[0].after(group);
        });
        // Giữ người đã tự chọn. Người được chọn sẵn theo khách trước thì đổi sang dev đầu tiên của khách này.
        const valid = [...people.options].some((o) => o.value === keep);
        people.value = keep && keep !== autoDev && valid ? keep : (devs[0] ?? '');
      });
      autoDev = devs[0] ?? '';
    };
    const reset = () => { found.hidden = true; fresh.hidden = true; nameInput.required = false; nameInput.disabled = true; };
    const look = async () => {
      const q = input.value.trim();
      if (q === last) return;
      last = q;
      const mine = ++turn;
      reset();
      if (!q) { setDevs([]); return; }
      try {
        const r = await fetch(`${pick.dataset.lookup}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
        if (!r.ok) throw new Error();
        const { domain, customer } = await r.json();
        if (mine !== turn) return;
        setDevs(customer?.devs ?? []);
        if (customer) {
          const name = document.createElement('strong');
          name.textContent = customer.name;
          const roles = [['PM', customer.pm], ['Account', customer.account], ['Dev', customer.devs.join(', ')]].filter(([, v]) => v).map(([k, v]) => `${k}: ${v}`).join(' · ');
          found.replaceChildren('Khách: ', name, roles ? ` · ${roles}` : '');
          if (!customer.devs.length) {
            const link = document.createElement('a');
            link.href = customer.url; link.textContent = 'Thêm dev cho khách này';
            found.append(' · ', link);
          }
          found.hidden = false;
        } else if (domain) {
          fresh.hidden = false; nameInput.disabled = false; nameInput.required = true;
          $('#customer-full').href = `${pick.dataset.create}?ticket=1&website=${encodeURIComponent(domain)}`;
        } else {
          const link = document.createElement('a');
          link.href = `${pick.dataset.create}?ticket=1&name=${encodeURIComponent(q)}`; link.textContent = 'Nhập luôn website, PM, Account, Dev';
          found.replaceChildren('Khách mới, sẽ được tạo khi lưu. ', link);
          found.hidden = false;
        }
      } catch { if (mine === turn) { last = null; nameInput.disabled = false; } }
    };
    let wait;
    input.addEventListener('input', () => { clearTimeout(wait); wait = setTimeout(look, 350); });
    input.addEventListener('change', look);
    reset();
    look();
  }
})();
