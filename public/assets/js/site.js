document.addEventListener('DOMContentLoaded', () => {
    const navToggle = document.getElementById('site-nav-toggle');
    const navMenu = document.getElementById('site-nav-menu');
    const siteHeader = document.getElementById('site-header');

    if (navToggle && navMenu) {
        const closeMenu = () => {
            navMenu.classList.remove('is-open');
            navToggle.setAttribute('aria-expanded', 'false');
            navToggle.setAttribute('aria-label', 'Abrir menu');
            document.body.classList.remove('menu-open');
        };

        navToggle.addEventListener('click', () => {
            const isOpen = navMenu.classList.toggle('is-open');
            navToggle.setAttribute('aria-expanded', String(isOpen));
            navToggle.setAttribute('aria-label', isOpen ? 'Fechar menu' : 'Abrir menu');
            document.body.classList.toggle('menu-open', isOpen);
        });

        navMenu.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', closeMenu);
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') closeMenu();
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 1024) closeMenu();
        });
    }

    if (siteHeader) {
        let previousScroll = window.scrollY;

        const updateHeader = () => {
            const currentScroll = window.scrollY;
            siteHeader.classList.toggle('is-scrolled', currentScroll > 20);

            if (navMenu && navMenu.classList.contains('is-open')) {
                previousScroll = currentScroll;
                return;
            }

            if (currentScroll > 140 && currentScroll > previousScroll + 5) {
                siteHeader.classList.add('is-hidden');
            } else if (currentScroll < previousScroll - 5 || currentScroll <= 20) {
                siteHeader.classList.remove('is-hidden');
            }

            previousScroll = currentScroll;
        };

        window.addEventListener('scroll', updateHeader, { passive: true });
        updateHeader();
    }

    document.querySelectorAll('[data-auto-dismiss]').forEach((el) => {
        const ms = parseInt(el.getAttribute('data-auto-dismiss') || '5000', 10);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transition = 'opacity 0.4s ease';
            setTimeout(() => el.remove(), 400);
        }, ms);
    });

    // Interactive public booking slot fetcher
    const procSelect = document.getElementById('booking-procedure');
    const profSelect = document.getElementById('booking-professional');
    const dateInput = document.getElementById('booking-date');
    const slotsContainer = document.getElementById('booking-slots');
    const timeHidden = document.getElementById('booking-time');
    const durationHint = document.getElementById('booking-procedure-meta');

    if (procSelect && dateInput && slotsContainer && timeHidden) {
        const apiEndpoint = slotsContainer.getAttribute('data-endpoint') || '/api/available-slots';

        const updateProcedureMeta = () => {
            const opt = procSelect.options[procSelect.selectedIndex];
            if (!opt || !opt.value) {
                if (durationHint) durationHint.textContent = '';
                return;
            }
            const dur = opt.getAttribute('data-duration') || '60';
            if (durationHint) {
                durationHint.textContent = `Duração estimada: ${dur} min · Investimento definido após avaliação`;
            }
        };

        // Região de status própria: anunciar só o resumo (buscando / N horários /
        // erro / horário escolhido), sem reler a grade inteira a cada troca.
        // A grade em si deixa de ser live region para não duplicar o anúncio.
        slotsContainer.removeAttribute('aria-live');
        const slotsStatus = document.createElement('p');
        slotsStatus.className = 'booking-slots-status visually-hidden';
        slotsStatus.setAttribute('role', 'status');
        slotsStatus.setAttribute('aria-live', 'polite');
        slotsContainer.insertAdjacentElement('afterend', slotsStatus);
        const announceSlots = (msg) => { slotsStatus.textContent = ''; requestAnimationFrame(() => { slotsStatus.textContent = msg; }); };

        // Qualquer troca de procedimento/profissional/data invalida o horário
        // escolhido e cancela/descarta a consulta anterior (AbortController +
        // token de sequência, caso a resposta velha chegue mesmo abortada).
        let slotsRequestSeq = 0;
        let slotsAbort = null;
        const clearSelectedTime = () => {
            timeHidden.value = '';
            slotsContainer.querySelectorAll('.slot-btn.is-selected').forEach((b) => {
                b.classList.remove('is-selected');
                b.setAttribute('aria-pressed', 'false');
            });
        };

        const loadSlots = async () => {
            const procedureId = procSelect.value;
            const date = dateInput.value;
            const profId = profSelect ? profSelect.value : '';
            const seq = ++slotsRequestSeq;
            if (slotsAbort) slotsAbort.abort();
            slotsAbort = ('AbortController' in window) ? new AbortController() : null;
            const isStale = () => seq !== slotsRequestSeq;

            clearSelectedTime();

            if (!procedureId || !date) {
                slotsContainer.removeAttribute('aria-busy');
                slotsContainer.innerHTML = '<p style="color:var(--ink-muted);font-size:0.86rem;margin:0;">Selecione um procedimento e uma data para visualizar os horários disponíveis.</p>';
                announceSlots('Selecione um procedimento e uma data para visualizar os horários disponíveis.');
                return;
            }

            slotsContainer.setAttribute('aria-busy', 'true');
            slotsContainer.innerHTML = '<p style="color:var(--accent-champagne);font-size:0.86rem;margin:0;">Consultando disponibilidade em tempo real...</p>';
            announceSlots('Consultando horários disponíveis...');

            try {
                const params = new URLSearchParams({ procedure_id: procedureId, date });
                if (profId) params.set('professional_id', profId);

                const res = await fetch(`${apiEndpoint}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: slotsAbort ? slotsAbort.signal : undefined
                });
                if (isStale()) return;
                if (!res.ok) throw new Error('slots-http-' + res.status);
                const data = await res.json();
                if (isStale()) return;
                const slots = Array.isArray(data.slots) ? data.slots : [];

                slotsContainer.removeAttribute('aria-busy');
                if (!slots.length) {
                    clearSelectedTime();
                    slotsContainer.innerHTML = '<p style="color:#EA9E9E;font-size:0.86rem;margin:0;">Nenhum horário disponível nesta data para a seleção atual. Experimente outro dia ou profissional.</p>';
                    announceSlots('Nenhum horário disponível nesta data para a seleção atual. Experimente outro dia ou profissional.');
                    return;
                }

                const grid = document.createElement('div');
                grid.className = 'slot-grid';
                grid.setAttribute('role', 'group');
                grid.setAttribute('aria-label', 'Horários disponíveis');

                slots.forEach((slot) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'slot-btn';
                    btn.textContent = slot.time;
                    btn.title = `Disponível até ${slot.end_time}`;
                    btn.setAttribute('aria-pressed', 'false');
                    btn.setAttribute('aria-label', `Selecionar horário ${slot.time}, disponível até ${slot.end_time}`);
                    btn.addEventListener('click', () => {
                        grid.querySelectorAll('.slot-btn').forEach((b) => {
                            b.classList.remove('is-selected');
                            b.setAttribute('aria-pressed', 'false');
                        });
                        btn.classList.add('is-selected');
                        btn.setAttribute('aria-pressed', 'true');
                        timeHidden.value = slot.time;
                        announceSlots(`Horário ${slot.time} selecionado.`);
                    });
                    grid.appendChild(btn);
                });

                slotsContainer.innerHTML = '';
                slotsContainer.appendChild(grid);
                announceSlots(slots.length === 1
                    ? '1 horário disponível. Escolha o horário para continuar.'
                    : `${slots.length} horários disponíveis. Escolha um horário para continuar.`);
            } catch (err) {
                if (isStale() || (err && err.name === 'AbortError')) return;
                slotsContainer.removeAttribute('aria-busy');
                clearSelectedTime();
                slotsContainer.innerHTML = '<p style="color:#EA9E9E;font-size:0.86rem;margin:0;">Não foi possível consultar os horários agora. Tente novamente.</p>';
                announceSlots('Não foi possível consultar os horários agora. Tente novamente.');
            }
        };

        procSelect.addEventListener('change', () => {
            updateProcedureMeta();
            loadSlots();
        });
        if (profSelect) profSelect.addEventListener('change', loadSlots);
        dateInput.addEventListener('change', loadSlots);

        updateProcedureMeta();
        if (procSelect.value && dateInput.value) {
            loadSlots();
        }
    }
});

/* Elevação: reveal, badge aberto agora, lightbox acessível */
(function(){
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var els = document.querySelectorAll('.reveal');
  if (reduced || !('IntersectionObserver' in window)) { els.forEach(function(e){e.classList.add('is-visible')}); }
  else { var io=new IntersectionObserver(function(es){es.forEach(function(en){if(en.isIntersecting){en.target.classList.add('is-visible');io.unobserve(en.target);}})},{threshold:.12}); els.forEach(function(e){io.observe(e)}); }

  var badge=document.querySelector('[data-open-badge]');
  if(badge){
    var now=new Date(), d=now.getDay(), mins=now.getHours()*60+now.getMinutes(), open=false, label='';
    if(d>=1&&d<=5){ open=mins>=510&&mins<1140; label=open?'Aberto agora · até 19h':'Fechado agora · seg–sex 8h30–19h'; }
    else if(d===6){ open=mins>=540&&mins<840; label=open?'Aberto agora · até 14h':'Fechado agora · sábado 9h–14h'; }
    else { label='Fechado hoje · seg–sex 8h30–19h'; }
    badge.classList.toggle('is-closed',!open);
    var txt=badge.querySelector('[data-open-text]'); if(txt) txt.textContent=label;
  }

  var items=[].slice.call(document.querySelectorAll('[data-lightbox-item]'));
  var box=document.querySelector('[data-lightbox]');
  if(items.length&&box){
    var img=box.querySelector('img'), cap=box.querySelector('figcaption'), idx=0, lastFocus=null;
    function show(i){ idx=(i+items.length)%items.length; img.src=items[idx].getAttribute('data-full'); img.alt=items[idx].getAttribute('data-caption')||''; cap.textContent=items[idx].getAttribute('data-caption')||''; }
    function open(i){ lastFocus=document.activeElement; show(i); box.classList.add('is-open'); box.setAttribute('aria-hidden','false'); box.querySelector('.lightbox-close').focus(); document.body.style.overflow='hidden'; }
    function close(){ box.classList.remove('is-open'); box.setAttribute('aria-hidden','true'); document.body.style.overflow=''; if(lastFocus) lastFocus.focus(); }
    items.forEach(function(el,i){ el.addEventListener('click',function(){open(i)}); });
    box.querySelector('.lightbox-close').addEventListener('click',close);
    box.querySelector('.lightbox-prev').addEventListener('click',function(){show(idx-1)});
    box.querySelector('.lightbox-next').addEventListener('click',function(){show(idx+1)});
    box.addEventListener('click',function(e){ if(e.target===box) close(); });
    document.addEventListener('keydown',function(e){ if(!box.classList.contains('is-open'))return;
      if(e.key==='Escape')close(); else if(e.key==='ArrowLeft')show(idx-1); else if(e.key==='ArrowRight')show(idx+1); });
  }
})();

/* Antes/depois demonstrativo + grade editorial em cascata (home) */
(function () {
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Slider antes/depois: o input range cobre a figura (arrastar, toque e
  // setas do teclado são nativos); aqui só sincronizamos o recorte CSS.
  document.querySelectorAll('[data-ba-slider]').forEach(function (fig) {
    var range = fig.querySelector('.ba-range');
    if (!range) return;
    var sync = function () {
      fig.style.setProperty('--ba-pos', range.value + '%');
      range.setAttribute('aria-valuetext', 'Antes visível em ' + range.value + '% da imagem demonstrativa');
    };
    range.addEventListener('input', sync);
    // Arrastar em qualquer ponto da figura posiciona o divisor ali.
    var dragging = false;
    var fromPointer = function (e) {
      var r = fig.getBoundingClientRect();
      if (!r.width) return;
      var pct = Math.round(Math.min(100, Math.max(0, ((e.clientX - r.left) / r.width) * 100)));
      range.value = String(pct);
      sync();
    };
    fig.addEventListener('pointerdown', function (e) { dragging = true; fromPointer(e); });
    fig.addEventListener('pointermove', function (e) { if (dragging) fromPointer(e); });
    window.addEventListener('pointerup', function () { dragging = false; });
    sync();
  });

  // Cascata: sem JS ou com reduced-motion o conteúdo já nasce visível;
  // o JS só arma o estado inicial quando pode animar com IntersectionObserver.
  document.querySelectorAll('[data-cascade]').forEach(function (grid) {
    var items = Array.prototype.slice.call(grid.querySelectorAll('.cascade-item'));
    if (reduced || !('IntersectionObserver' in window) || !items.length) return;
    items.forEach(function (item, i) {
      item.style.setProperty('--d', ((i % 4) * 90) + 'ms');
    });
    grid.classList.add('is-armed');
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) {
          en.target.classList.add('is-in');
          io.unobserve(en.target);
        }
      });
    }, { threshold: 0.15, rootMargin: '0px 0px -8% 0px' });
    items.forEach(function (item) { io.observe(item); });
  });
})();

/* Assistente virtual demonstrativo + confirmação (JS local, sem API externa) */
(function () {
  document.querySelectorAll('[data-close-alert]').forEach(function (btn) {
    btn.addEventListener('click', function () { if (btn.parentElement) btn.parentElement.remove(); });
  });
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm') || 'Confirma esta operação?')) event.preventDefault();
    });
  });
  document.querySelectorAll('[data-print-confirmation]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });

  var root = document.querySelector('[data-smile-contact]');
  var dataEl = document.getElementById('smile-chat-data');
  if (!root || !dataEl) return;
  var data;
  try { data = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }
  var clinic = data.clinic || {};
  var urls = data.urls || { booking: '/agendamento', portal: '/minha-consulta', procedures: '/procedimentos' };
  var client = data.client || null;
  var panel = root.querySelector('[data-smile-chat]');
  var toggle = root.querySelector('[data-smile-chat-toggle]');
  var closeBtn = root.querySelector('[data-smile-chat-close]');
  var messages = root.querySelector('[data-smile-chat-messages]');
  var actions = root.querySelector('[data-smile-chat-actions]');
  var form = root.querySelector('[data-smile-chat-form]');
  var input = root.querySelector('[data-smile-chat-input]');
  if (!panel || !toggle || !messages || !actions || !form || !input) return;
  root.classList.add('is-enhanced');

  var greeted = false;
  var lastFocus = null;

  function addMessage(text, who, links) {
    var div = document.createElement('div');
    div.className = 'smile-msg' + (who === 'user' ? ' is-user' : '');
    div.textContent = text;
    (links || []).forEach(function (link) {
      div.appendChild(document.createElement('br'));
      var a = document.createElement('a');
      a.href = link.href;
      a.textContent = link.label;
      if (link.external) { a.target = '_blank'; a.rel = 'noopener'; }
      div.appendChild(a);
    });
    messages.appendChild(div);
    messages.scrollTop = messages.scrollHeight;
    return div;
  }

  function bookedText() {
    if (!client) return null;
    return client.confirmationTitle + ', ' + client.firstName + '. Está marcado: ' +
      client.procedure + ', ' + client.weekday + ' ' + client.date + ' às ' + client.time +
      ', com ' + client.professional + '. Status: ' + client.status +
      '. Código: ' + client.code + '. Local: ' + clinic.address + '.';
  }

  function balanceText() {
    if (!client) return null;
    if (!client.hasContract) {
      return 'Ainda não há contrato nem sinal registrados para a sua solicitação. Os valores são definidos após a avaliação e a confirmação do plano; quando a clínica registrar, total, sinal e quanto falta aparecem aqui e na Minha Consulta.';
    }
    return 'Seus valores: total ' + client.total + ', sinal/já pago ' + client.paid +
      ', quanto falta ' + client.balance + '. Situação: ' + client.financialStatus +
      '. Os pagamentos são registrados pela clínica; não há cobrança online aqui.';
  }

  var flows = {
    agendar: function () {
      addMessage('Para agendar sua avaliação, escolha o procedimento, o dia e um horário disponível. Ao enviar, você recebe um código para acompanhar tudo na Minha Consulta.', 'bot',
        [{ href: urls.booking, label: 'Agendar avaliação →' }]);
    },
    consulta: function () {
      if (client) { addMessage(bookedText(), 'bot'); return; }
      addMessage('Na Minha Consulta você entra com o código de acompanhamento e o telefone ou e-mail do agendamento, e vê procedimento, data, horário, especialista, sinal pago e quanto falta.', 'bot',
        [{ href: urls.portal, label: 'Abrir Minha Consulta →' }]);
    },
    saldo: function () {
      if (client) { addMessage(balanceText(), 'bot'); return; }
      addMessage('Para ver sinal pago e quanto falta, entre na Minha Consulta com seu código. Por segurança, eu só mostro valores para quem já entrou na própria área.', 'bot',
        [{ href: urls.portal, label: 'Entrar na Minha Consulta →' }]);
    },
    procedimentos: function () {
      addMessage('Temos odontologia estética, implantes, ortodontia e harmonização facial. O investimento é definido após a avaliação, de forma individual, sem preço tabelado no site.', 'bot',
        [{ href: urls.procedures, label: 'Ver procedimentos →' }, { href: urls.booking, label: 'Agendar avaliação →' }]);
    },
    horarios: function () {
      addMessage('Estamos na ' + clinic.address + '. Horários: ' + clinic.hours +
        '. Telefone ' + clinic.phone + ' · WhatsApp ' + clinic.whatsapp + ' · ' + clinic.email + '.', 'bot');
    },
    remarcar: function () {
      addMessage('Para cancelar ou remarcar, fale com a equipe pelo WhatsApp' +
        (client ? ' — a mensagem já vai com seu código ' + client.code + ' para a clínica identificar sua consulta' : '') +
        '. Eu não cancelo pelo chat, para ninguém perder o horário por engano.', 'bot',
        [{ href: data.whatsappUrl, label: 'Remarcar pelo WhatsApp →', external: true }]);
    },
    whatsapp: function () {
      addMessage('Claro. Toque abaixo para falar com a equipe no WhatsApp (número demonstrativo nesta apresentação).', 'bot',
        [{ href: data.whatsappUrl, label: 'Abrir WhatsApp →', external: true }]);
    }
  };

  function renderActions() {
    actions.innerHTML = '';
    var items = client
      ? [['consulta', 'O que está marcado?'], ['saldo', 'Quanto falta?'], ['remarcar', 'Remarcar'], ['horarios', 'Horários e local'], ['whatsapp', 'WhatsApp']]
      : [['agendar', 'Agendar avaliação'], ['consulta', 'Minha Consulta'], ['procedimentos', 'Procedimentos e valores'], ['horarios', 'Horários e local'], ['remarcar', 'Cancelar / remarcar'], ['whatsapp', 'WhatsApp']];
    items.forEach(function (item) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = item[1];
      b.addEventListener('click', function () {
        addMessage(item[1], 'user');
        flows[item[0]]();
      });
      actions.appendChild(b);
    });
  }

  function normalize(text) {
    return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }

  function answer(raw) {
    var q = normalize(raw);
    if (/(quanto falta|saldo|paguei|pago|sinal|devo|valor total|falta pagar)/.test(q)) return flows.saldo();
    if (/(o que esta marcado|meu horario|minha consulta|quando|que dia|especialista|com quem|confirmad)/.test(q)) return flows.consulta();
    if (/(cancel|remarc|adiar|trocar.*horario|mudar.*horario)/.test(q)) return flows.remarcar();
    if (/(whats|telefone|falar com|atendente|humano|equipe)/.test(q)) return flows.whatsapp();
    if (/(horario|endereco|onde|local|abre|fecha|funcionamento)/.test(q)) return flows.horarios();
    if (/(preco|valor|quanto custa|procedimento|botox|faceta|implante|clareamento|aparelho|limpeza)/.test(q)) return flows.procedimentos();
    if (/(agendar|marcar|avaliacao|consulta nova|quero ir)/.test(q)) return flows.agendar();
    if (/(oi|ola|bom dia|boa tarde|boa noite)/.test(q)) {
      addMessage(client
        ? 'Olá, ' + client.firstName + '! Posso te mostrar o que está marcado, quanto falta, ou te passar para o WhatsApp da equipe.'
        : 'Olá! Sou o assistente virtual demonstrativo da Clínica Smile. Posso ajudar com agendamento, Minha Consulta, procedimentos, horários e WhatsApp.', 'bot');
      return;
    }
    addMessage('Ainda não sei responder isso por aqui. Posso ajudar com: agendar avaliação, Minha Consulta, procedimentos e valores, horários e local, cancelar/remarcar ou falar no WhatsApp.', 'bot');
  }

  function openChat() {
    lastFocus = document.activeElement;
    panel.hidden = false;
    toggle.setAttribute('aria-expanded', 'true');
    if (!greeted) {
      greeted = true;
      addMessage(client
        ? 'Olá, ' + client.firstName + '! ' + bookedText() + '\nQuer saber quanto falta ou falar com a equipe?'
        : 'Olá! Sou o assistente virtual demonstrativo da Clínica Smile. Como posso ajudar?', 'bot');
      renderActions();
    }
    input.focus();
  }

  function closeChat() {
    panel.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  toggle.addEventListener('click', function () {
    if (panel.hidden) openChat(); else closeChat();
  });
  closeBtn.addEventListener('click', closeChat);
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !panel.hidden) closeChat();
  });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var text = input.value.trim();
    if (!text) return;
    addMessage(text, 'user');
    input.value = '';
    answer(text);
  });
})();
