'use strict';
(() => {
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const store = {
    get(key) { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* bộ nhớ đầy hoặc bị chặn */ } },
    del(key) { try { localStorage.removeItem(key); } catch { /* bỏ qua */ } },
  };

  // ---- Bản nháp: giữ chữ đã gõ khi chuyển màn hình hoặc mất kết nối ----
  const draftFields = (form) => $$('textarea[name], input[type=text][name]', form).filter((el) => !el.dataset.noDraft);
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
        drop.addEventListener('click', () => { store.del(key); draftFields(form).forEach((el) => { el.value = el.defaultValue; }); bar.remove(); });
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
    const data = new FormData(form, button || undefined);
    const buttons = $$('button[type=submit], button:not([type])', form);
    const hasFiles = $$('input[type=file]', form).some((el) => el.files.length);
    const label = button?.textContent;
    buttons.forEach((b) => { b.disabled = true; });
    $('.form-errors', form)?.remove();
    const xhr = new XMLHttpRequest();
    xhr.open('POST', form.action);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Form', '1');
    if (button) button.textContent = 'Đang lưu…';
    if (hasFiles && button) xhr.upload.addEventListener('progress', (e) => { if (e.lengthComputable) button.textContent = `Đang tải ${Math.round(e.loaded * 100 / e.total)}%`; });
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
    const input = form && $('input[type=file][multiple]', form);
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
    const people = form.elements.assignee;
    let last = null;
    let turn = 0;
    const setDevs = (devs) => {
      const keep = people.value;
      $('optgroup[label="Dev của khách"]', people)?.remove();
      if (devs.length) {
        const group = document.createElement('optgroup');
        group.label = 'Dev của khách';
        group.append(...devs.map((name) => new Option(name, name)));
        people.options[0].after(group);
      }
      const names = [...people.options].map((o) => o.value);
      // Giữ người đã chọn nếu vẫn hợp lệ, nếu không thì lấy dev đầu tiên của khách.
      people.value = keep && names.includes(keep) ? keep : (devs[0] ?? '');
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
