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

  // ---- Trường phụ thuộc: data-show="tên trường=giá trị1|giá trị2" ----
  const toggles = $$('[data-show]');
  const fieldValue = (form, name) => {
    const els = $$(`[name="${name}"]`, form);
    const box = els.find((el) => el.type === 'checkbox');
    if (box) return box.checked ? '1' : '';
    const radio = els.find((el) => el.type === 'radio');
    if (radio) return els.find((el) => el.checked)?.value ?? '';
    return els[0]?.selectedOptions?.[0]?.dataset.kind ?? els[0]?.value ?? '';
  };
  const applyToggles = () => toggles.forEach((el) => {
    const [name, values] = el.dataset.show.split('=');
    const show = values.split('|').includes(fieldValue(el.closest('form'), name));
    el.hidden = !show;
    $$('input, select, textarea', el).forEach((f) => { f.disabled = !show; });
  });
  document.addEventListener('change', applyToggles);

  // ---- Chọn nhóm rồi chọn thành viên ----
  $$('select[data-members]').forEach((select) => {
    const form = select.closest('form');
    const team = $(`[name="${select.dataset.members}"]`, form);
    const options = $$('option[data-team]', select).map((o) => o.cloneNode(true));
    const fill = () => {
      const keep = select.value;
      $$('option[data-team]', select).forEach((o) => o.remove());
      const list = options.filter((o) => o.dataset.team === team.value);
      list.forEach((o) => select.append(o.cloneNode(true)));
      const preferred = team.selectedOptions[0]?.dataset.default;
      select.value = list.some((o) => o.value === keep) ? keep : (list.some((o) => o.value === preferred) ? preferred : '');
      select.dispatchEvent(new Event('change', { bubbles: true }));
    };
    team.addEventListener('change', fill);
    fill();
  });
  $$('[data-recipient]').forEach((out) => {
    const select = out.closest('form').querySelector('select[data-members]');
    const show = () => { const o = select.selectedOptions[0]; out.textContent = o?.dataset.email ? `Thư giao việc sẽ gửi tới ${o.dataset.email}${o.dataset.verified ? '' : ' (email chưa xác minh, hãy bỏ chọn gửi email)'}` : ''; };
    select.addEventListener('change', show); show();
  });

  // ---- Biểu mẫu tạo ticket ----
  const create = $('#ticket-form');
  if (create) {
    const matrix = JSON.parse(create.dataset.matrix);
    const sites = JSON.parse($('#site-data').textContent);
    const site = $('[name=website_id]', create);
    let touched = false;
    const suggest = () => {
      const p = matrix[create.elements.impact.value]?.[create.elements.urgency.value];
      if (p && !touched) create.elements.priority.value = p;
      $('#priority-hint').textContent = p ? `Gợi ý theo ảnh hưởng và độ khẩn: ${p}` + (create.elements.priority.value !== p ? '. Khác gợi ý thì cần ghi lý do.' : '') : '';
    };
    create.elements.priority.addEventListener('change', () => { touched = true; suggest(); });
    ['impact', 'urgency'].forEach((n) => create.elements[n].addEventListener('change', suggest));
    const setSite = () => {
      const s = sites[site.value];
      create.elements.customer_id.value = s?.customer_id ?? '';
      $('#customer-name').textContent = s ? s.customer : 'Chọn website để điền khách hàng';
      const fill = (name, rows, empty) => { const el = create.elements[name]; const keep = el.value; el.replaceChildren(new Option(empty, ''), ...rows.map((r) => new Option(r.label, r.id))); el.value = rows.some((r) => String(r.id) === keep) ? keep : ''; };
      fill('contact_id', s?.contacts ?? [], 'Chưa có trong danh bạ');
      fill('service_id', s?.services ?? [], 'Chưa xác định');
      const from = create.elements.sender_email.value.toLowerCase();
      const match = s?.contacts.find((c) => c.email === from);
      if (match) create.elements.contact_id.value = match.id;
      if (s?.team && !create.dataset.team) pickTeam(s.team);
    };
    const pickTeam = (id) => { const t = $('[name="assign[team_id]"]', create); if (t) { t.value = id; t.dispatchEvent(new Event('change')); } };
    site.addEventListener('change', setSite);
    create.elements.contact_id.addEventListener('change', () => {
      const c = sites[site.value]?.contacts.find((x) => String(x.id) === create.elements.contact_id.value);
      if (c && !create.elements.sender_email.value) { create.elements.sender_email.value = c.email; create.elements.sender_name.value ||= c.name ?? ''; }
    });
    create.elements.category_id.addEventListener('change', (e) => {
      const o = e.target.selectedOptions[0];
      if (o?.dataset.team) { create.dataset.team = '1'; pickTeam(o.dataset.team); }
      $('#category-steps').textContent = o?.dataset.steps ? `Checklist sẽ được chép vào ticket: ${o.dataset.steps}` : '';
    });
    setSite(); suggest();
  }
  $$('[data-insert]').forEach((b) => b.addEventListener('click', () => {
    const el = $(b.dataset.insert);
    el.value = (el.value ? el.value + '\n\n' : '') + b.dataset.text;
    el.dispatchEvent(new Event('input', { bubbles: true })); el.focus();
  }));
  $$('[data-add-row]').forEach((b) => b.addEventListener('click', () => {
    const list = $(b.dataset.addRow);
    const row = $('template', list).content.cloneNode(true);
    const index = Date.now();
    $$('[name]', row).forEach((el) => { el.name = el.name.replace('__i', index); });
    list.append(row);
    list.lastElementChild.querySelector('input')?.focus();
  }));
  document.addEventListener('click', (e) => { const b = e.target.closest('[data-remove-row]'); if (b) b.closest('[data-row]').remove(); });

  // ---- Lọc nhanh trong danh sách chọn dài ----
  $$('input[data-filter]').forEach((input) => {
    const select = $(input.dataset.filter);
    const all = [...select.options].map((o) => o.cloneNode(true));
    input.addEventListener('input', () => {
      const q = input.value.toLowerCase().replace(/^https?:\/\/(www\.)?/, '').split('/')[0].trim();
      const keep = select.value;
      const found = all.filter((o) => !o.value || o.textContent.toLowerCase().includes(q));
      select.replaceChildren(...found.map((o) => o.cloneNode(true)));
      const real = found.filter((o) => o.value);
      select.value = q && real.length === 1 ? real[0].value : (found.some((o) => o.value === keep) ? keep : '');
      if (select.value !== keep) select.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  // ---- Mẫu thư ----
  const mail = $('#mail-form');
  if (mail) {
    const templates = JSON.parse($('#template-data').textContent);
    $('#template').addEventListener('change', (e) => {
      const t = templates.find((x) => x.code === e.target.value);
      if (!t || (mail.elements.body.value.trim() && !window.confirm('Thay nội dung đang soạn bằng mẫu này?'))) return;
      mail.elements.body.value = t.body;
      mail.elements.kind.value = t.kind;
      mail.elements.body.dispatchEvent(new Event('input', { bubbles: true }));
    });
    const left = () => {
      const names = [...new Set([...mail.elements.body.value.matchAll(/\{\{\s*([^{}]+?)\s*\}\}/g)].map((m) => m[1]))];
      $('#unfilled').textContent = names.length ? `Còn ${names.length} chỗ cần điền: ${names.join(', ')}` : '';
    };
    mail.elements.body.addEventListener('input', left); left();
  }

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

  // ---- Bộ đếm giờ và thông báo ----
  const clocks = $$('[data-since]');
  const tick = () => clocks.forEach((el) => {
    const s = Math.max(0, Math.floor(Date.now() / 1000 - Number(el.dataset.since)));
    el.textContent = [Math.floor(s / 3600), Math.floor(s / 60) % 60, s % 60].map((n) => String(n).padStart(2, '0')).join(':');
  });
  if (clocks.length) { tick(); setInterval(tick, 1000); }
  const bell = $('[data-poll]');
  if (bell) setInterval(async () => {
    if (document.hidden) return;
    try {
      const r = await fetch(bell.dataset.poll, { headers: { Accept: 'application/json' } });
      if (!r.ok) return;
      const { unread } = await r.json();
      const badge = $('.count', bell);
      badge.textContent = unread; badge.hidden = !unread;
    } catch { /* thử lại lần sau */ }
  }, 45000);

  // Mở đúng tab hoặc hộp thoại theo địa chỉ.
  const open = location.hash.length > 1 ? document.getElementById(location.hash.slice(1)) : null;
  if (open?.classList.contains('modal')) bootstrap.Modal.getOrCreateInstance(open).show();
  $$('[data-bs-toggle=tab]').forEach((t) => {
    if (t.dataset.bsTarget === location.hash) bootstrap.Tab.getOrCreateInstance(t).show();
    t.addEventListener('shown.bs.tab', () => history.replaceState(null, '', t.dataset.bsTarget));
  });
  applyToggles();
})();
