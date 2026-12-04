/* Top Green Seguros · LP Seguro de Moto */
(function () {
  // Número do WhatsApp da Top Green (DDI+DDD+número, só dígitos): (11) 97267-0111
  const WHATSAPP_NUMBER = '5511972670111';
  const WHATSAPP_MSG = 'Olá, quero fazer uma cotação de seguro para minha moto!';

  const waLink = (text) => {
    const t = encodeURIComponent(text);
    return WHATSAPP_NUMBER ? `https://wa.me/${WHATSAPP_NUMBER}?text=${t}` : `https://api.whatsapp.com/send?text=${t}`;
  };

  const trackLead = (event, source) => {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ event, lead_source: source });
  };

  document.querySelectorAll('[data-whats]').forEach((a) => { a.href = waLink(WHATSAPP_MSG); });
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[data-whats], a[data-whats-quote]');
    if (link) trackLead('whatsapp_lead_click', link.hasAttribute('data-whats-quote') ? 'quote_form' : 'direct_cta');
  });

  // ---------- Marcas e modelos (foco 125 a 300 cc) ----------
  const MOTOS = {
    Honda: ['CG 160 Fan', 'CG 160 Titan', 'CG 160 Start', 'CG 160 Cargo', 'Biz 125', 'Pop 110i', 'Bros 160', 'XRE 190', 'CB 300F Twister', 'XRE 300', 'Elite 125', 'PCX 160', 'Outro modelo'],
    Yamaha: ['Factor 150', 'Fazer FZ15', 'Fazer FZ25', 'NMax 160', 'Crosser 150', 'Lander 250', 'XMax 250', 'Fluo 125', 'Neo 125', 'Outro modelo'],
    Suzuki: ['Yes 125', 'Intruder 125', 'Burgman 125', 'Outro modelo'],
    Shineray: ['Jet 125', 'Worker 125', 'Phoenix 50', 'Outro modelo'],
    Haojue: ['DK 150', 'DR 160', 'NK 150', 'Outro modelo'],
    Dafra: ['Apache 160', 'Citycom 300', 'NH 190', 'Outro modelo'],
    Outra: ['Outro modelo'],
  };

  const $ = (s, r = document) => r.querySelector(s);
  const nome = $('#nome');
  const whats = $('#whats');
  const marca = $('#marca');
  const modelo = $('#modelo');
  const ano = $('#ano');
  const form = $('#quoteForm');
  const quote = $('#cotar');

  Object.keys(MOTOS).forEach((m) => marca.add(new Option(m, m)));
  ano.add(new Option('Selecione', ''));
  for (let y = 2027; y >= 2000; y--) ano.add(new Option(String(y), String(y)));

  marca.addEventListener('change', () => {
    modelo.innerHTML = '';
    modelo.add(new Option('Selecione', ''));
    if (!marca.value) { modelo.disabled = true; return; }
    MOTOS[marca.value].forEach((m) => modelo.add(new Option(m, m)));
    modelo.disabled = false;
  });

  whats.addEventListener('input', () => {
    const d = whats.value.replace(/\D/g, '').slice(0, 11);
    let v = d;
    if (d.length > 2) v = `(${d.slice(0, 2)}) ${d.slice(2)}`;
    if (d.length > 7) v = `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
    whats.value = v;
  });

  // ---------- Validação ----------
  const rules = {
    nome: (el) => el.value.trim().length >= 2,
    whats: (el) => el.value.replace(/\D/g, '').length >= 10,
    marca: (el) => !!el.value,
    modelo: (el) => !!el.value,
    ano: (el) => !!el.value,
  };
  const check = (els) => {
    let ok = true;
    els.forEach((el) => {
      const valid = rules[el.name](el);
      el.closest('.field').classList.toggle('is-invalid', !valid);
      if (!valid && ok) { el.focus(); ok = false; }
    });
    return ok;
  };
  form.addEventListener('input', (e) => {
    const f = e.target.closest('.field');
    if (f && f.classList.contains('is-invalid') && rules[e.target.name]?.(e.target)) f.classList.remove('is-invalid');
  });
  form.addEventListener('change', (e) => {
    const f = e.target.closest('.field');
    if (f && f.classList.contains('is-invalid') && rules[e.target.name]?.(e.target)) f.classList.remove('is-invalid');
  });

  const motoTxt = () => `${marca.value === 'Outra' ? '' : marca.value + ' '}${modelo.value} ${ano.value}`.trim();

  const submitButton = form.querySelector('button[type="submit"]');
  const status = $('#quoteStatus');
  const params = new URLSearchParams(location.search);
  let submissionId = null;
  let sending = false;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (sending || !check([nome, whats, marca, modelo, ano])) return;
    if (!submissionId) submissionId = crypto.randomUUID();
    sending = true;
    submitButton.disabled = true;
    status.textContent = 'Enviando seus dados…';
    const payload = {
      submission_id: submissionId,
      nome: nome.value.trim(),
      whats: whats.value,
      marca: marca.value,
      modelo: modelo.value,
      ano: ano.value,
      website: form.elements.website.value,
      utm_source: params.get('utm_source') || '',
      utm_medium: params.get('utm_medium') || '',
      utm_campaign: params.get('utm_campaign') || '',
      utm_content: params.get('utm_content') || '',
      utm_term: params.get('utm_term') || '',
      gclid: params.get('gclid') || '',
      page_url: location.origin + location.pathname + location.search,
    };
    try {
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 20000);
      let response;
      try {
        response = await fetch('/lead.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
          signal: controller.signal,
        });
      } finally {
        clearTimeout(timeout);
      }
      const result = await response.json();
      if (!response.ok || result.saved !== true) throw new Error('save_failed');
    } catch (_error) {
      status.textContent = 'Não foi possível enviar agora. Confira sua conexão e tente novamente.';
      submitButton.disabled = false;
      sending = false;
      return;
    }
    status.textContent = '';
    trackLead('lead_form_completed', 'quote_form');
    const msg = `${WHATSAPP_MSG}\n\nNome: ${nome.value.trim()}\nMoto: ${motoTxt()}`;
    const done = $('.quote__done');
    done.querySelector('[data-nome]').textContent = nome.value.trim().split(' ')[0];
    done.querySelector('[data-moto]').textContent = motoTxt();
    done.querySelector('[data-whats-quote]').href = waLink(msg);
    $('.quote__fields').hidden = true;
    done.classList.add('is-active');
    done.classList.add('is-ready');
    quote.classList.add('is-done');
  });

  // ---------- Barra fixa mobile ----------
  const sticky = $('#stickyCta');
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(([en]) => sticky.classList.toggle('is-visible', !en.isIntersecting && en.boundingClientRect.top < 0))
      .observe(quote);
  }
})();
