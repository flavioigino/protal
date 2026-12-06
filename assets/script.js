/**
 * neraimob.com.br — Script Vanilla JS + AJAX
 * - Menu mobile, animações .reveal, formulário de contato e switch Mensal/Anual
 * - Planos (nome, preço, lista de módulos, periodicidade mensal/anual) carregados da base do Nera Central Laravel
 * - Formulários POST de contratação para https://central.neraimob.com.br/contratar com plano, plano_id e periodo
 * - Abas interativas da seção 03 · Imaginar com delegação de eventos (100% clicável)
 * - Push via AJAX do WordPress neraimob.com.br/blog
 */
(function () {
  'use strict';

  function escHtml(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function ativarTela(btn) {
    if (!btn) return;
    var telasWrap = btn.closest('[data-telas-showcase]') || document.querySelector('[data-telas-showcase]');
    if (!telasWrap) return;

    var tabs = telasWrap.querySelectorAll('[data-tela-tab]');
    var img = telasWrap.querySelector('[data-tela-img]');
    var urlEl = telasWrap.querySelector('[data-tela-url]');
    var titleEl = telasWrap.querySelector('[data-tela-title]');
    var descEl = telasWrap.querySelector('[data-tela-desc]');
    var listEl = telasWrap.querySelector('[data-tela-bullets]');

    tabs.forEach(function (t) {
      var on = t === btn;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', String(on));
    });

    if (img) {
      var nextSrc = btn.getAttribute('data-img') || '';
      if (nextSrc) img.setAttribute('src', nextSrc);
      img.setAttribute('alt', btn.getAttribute('data-title') || 'Tela do sistema nera imob');
    }
    if (urlEl) {
      urlEl.textContent = btn.getAttribute('data-url') || 'suaimobiliaria.neraimob.com.br';
    }
    if (titleEl) {
      titleEl.textContent = btn.getAttribute('data-title') || '';
    }
    if (descEl) {
      descEl.textContent = btn.getAttribute('data-desc') || '';
    }
    if (listEl) {
      var itens = (btn.getAttribute('data-bullets') || '').split('|').filter(Boolean);
      listEl.innerHTML = itens.map(function (txt) {
        return '<li><span class="telas-check">&#10003;</span><span>' + escHtml(txt) + '</span></li>';
      }).join('');
    }
  }

  // Delegação global para garantir que cliques nas abas de 03 · Imaginar funcionem sempre
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-tela-tab]') : null;
    if (!btn) return;
    e.preventDefault();
    ativarTela(btn);
  });

  function init() {
    // 1. Menu mobile
    try {
      var toggle = document.querySelector('.mobile-toggle');
      if (toggle) {
        toggle.addEventListener('click', function () {
          var nav = document.querySelector('.links');
          if (!nav) return;
          var open = nav.classList.toggle('open');
          toggle.setAttribute('aria-expanded', String(open));
        });
      }

      document.querySelectorAll('.links a').forEach(function (a) {
        a.addEventListener('click', function () {
          var nav = document.querySelector('.links');
          if (nav) nav.classList.remove('open');
        });
      });
    } catch (err) {}

    // 2. Animação .reveal
    try {
      if ('IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function (entries) {
          entries.forEach(function (e) {
            if (e.isIntersecting) {
              e.target.classList.add('visible');
              observer.unobserve(e.target);
            }
          });
        }, { threshold: 0.07 });
        document.querySelectorAll('.reveal').forEach(function (el) { observer.observe(el); });
      } else {
        document.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('visible'); });
      }
    } catch (err) {
      document.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('visible'); });
    }

    // 3. Planos carregados da base de dados do Nera Central Laravel (nome, preço, módulos, anual/mensal)
    try {
      var centralUrl = (window.NERA_CENTRAL_URL || 'https://central.neraimob.com.br').replace(/\/$/, '');
      var prices = {};

      if (window.NERA_CENTRAL_PRICES && typeof window.NERA_CENTRAL_PRICES === 'object') {
        Object.keys(window.NERA_CENTRAL_PRICES).forEach(function (k) {
          prices[k.toLowerCase()] = window.NERA_CENTRAL_PRICES[k];
        });
      }

      var currentPeriod = 'anual';

      function resolverPeriodoPlano(p, period) {
        if (!p) return period;
        var dispAnual = p.disponivel_anual !== false;
        var dispMensal = p.disponivel_mensal !== false;
        if (period === 'anual' && !dispAnual && dispMensal) return 'mensal';
        if (period === 'mensal' && !dispMensal && dispAnual) return 'anual';
        return period;
      }

      function aplicarDadosNosCards(period) {
        currentPeriod = period === 'mensal' ? 'mensal' : 'anual';

        document.querySelectorAll('[data-billing]').forEach(function (b) {
          b.setAttribute('aria-pressed', String(b.getAttribute('data-billing') === currentPeriod));
        });

        // Nome do plano
        document.querySelectorAll('[data-plan-name]').forEach(function (el) {
          var slug = String(el.getAttribute('data-plan-name') || '').toLowerCase();
          if (prices[slug] && prices[slug].nome) {
            el.textContent = prices[slug].nome;
          }
        });

        // Subtítulo do plano
        document.querySelectorAll('[data-plan-subtitle]').forEach(function (el) {
          var slug = String(el.getAttribute('data-plan-subtitle') || '').toLowerCase();
          if (prices[slug] && prices[slug].subtitulo) {
            el.textContent = prices[slug].subtitulo;
          }
        });

        // Contagem de módulos
        document.querySelectorAll('[data-plan-mcount]').forEach(function (el) {
          var slug = String(el.getAttribute('data-plan-mcount') || '').toLowerCase();
          var p = prices[slug];
          if (!p) return;
          if (p.modulos_qtd) {
            el.textContent = p.modulos_qtd;
          } else if (Array.isArray(p.modulos) && p.modulos.length) {
            el.textContent = p.modulos.length === 1 ? '1 módulo' : (p.modulos.length + ' módulos');
          }
        });

        // Lista real de módulos vinculados ao plano no Laravel Central
        document.querySelectorAll('[data-plan-modules]').forEach(function (ul) {
          var slug = String(ul.getAttribute('data-plan-modules') || '').toLowerCase();
          var p = prices[slug];
          if (!p || !Array.isArray(p.modulos) || !p.modulos.length) return;
          ul.innerHTML = p.modulos.map(function (m) {
            var txt = String(m || '').trim();
            if (!txt) return '';
            if (txt.slice(-1) === ':') {
              return '<li><b>' + escHtml(txt) + '</b></li>';
            }
            return '<li>' + escHtml(txt) + '</li>';
          }).join('');
        });

        // Texto do botão CTA ("Testar o [Nome] grátis ↗")
        document.querySelectorAll('[data-plan-cta]').forEach(function (btn) {
          var slug = String(btn.getAttribute('data-plan-cta') || '').toLowerCase();
          if (prices[slug] && prices[slug].nome) {
            btn.textContent = 'Testar o ' + prices[slug].nome + ' grátis ↗';
          }
        });

        // Preço do plano conforme periodicidade (anual ou mensal)
        document.querySelectorAll('[data-plan]').forEach(function (el) {
          var slug = String(el.getAttribute('data-plan') || '').toLowerCase();
          var p = prices[slug];
          if (!p) return;
          var perEfetivo = resolverPeriodoPlano(p, currentPeriod);
          var valorFmt = perEfetivo === 'anual' ? (p.anual || p.mensal) : (p.mensal || p.anual);
          if (valorFmt) {
            el.textContent = 'R$ ' + valorFmt;
          }
        });

        // Descrição da periodicidade (anual ou mensal)
        document.querySelectorAll('[data-charge]').forEach(function (el) {
          var slug = String(el.getAttribute('data-charge') || '').toLowerCase();
          var p = slug ? prices[slug] : null;
          var perEfetivo = resolverPeriodoPlano(p, currentPeriod);
          if (p && p.disponivel_anual === false && p.disponivel_mensal !== false) {
            el.textContent = 'Plano mensal · cobrança mensal';
          } else if (p && p.disponivel_mensal === false && p.disponivel_anual !== false) {
            el.textContent = 'Plano anual · cobrança anual';
          } else {
            el.textContent = perEfetivo === 'anual'
              ? 'Valor mensal equivalente · cobrança anual'
              : 'Cobrança mensal';
          }
        });

        // Atualiza inputs hidden dos formulários POST de contratação (central.neraimob.com.br/contratar)
        document.querySelectorAll('form[data-checkout-form]').forEach(function (formEl) {
          var slug = String(formEl.getAttribute('data-checkout-form') || '').toLowerCase();
          var p = prices[slug];
          var perEfetivo = resolverPeriodoPlano(p, currentPeriod);

          formEl.setAttribute('method', 'post');
          formEl.setAttribute('action', centralUrl + '/contratar');

          var periodoInput = formEl.querySelector('input[name="periodo"]');
          if (periodoInput) {
            periodoInput.value = perEfetivo;
          }
          var planoIdInput = formEl.querySelector('input[name="plano_id"]');
          if (planoIdInput && p) {
            var idAlvo = perEfetivo === 'anual' ? (p.id_anual || p.id_mensal || '') : (p.id_mensal || p.id_anual || '');
            planoIdInput.value = idAlvo ? String(idAlvo) : '';
          }
        });

        // Compatibilidade com links legados
        document.querySelectorAll('a[data-checkout]').forEach(function (el) {
          var slug = String(el.getAttribute('data-checkout') || 'inter').toLowerCase();
          var perEfetivo = resolverPeriodoPlano(prices[slug], currentPeriod);
          el.setAttribute('href', centralUrl + '/contratar?plano=' + encodeURIComponent(slug) + '&periodo=' + encodeURIComponent(perEfetivo));
        });
      }

      document.querySelectorAll('[data-billing]').forEach(function (b) {
        b.addEventListener('click', function () {
          aplicarDadosNosCards(b.getAttribute('data-billing'));
        });
      });

      if (document.querySelector('[data-plan]') || document.querySelector('[data-checkout-form]')) {
        aplicarDadosNosCards('anual');

        var apiPlanosUrl = window.NERA_PLANOS_API || (centralUrl + '/api/publico/planos');
        fetch(apiPlanosUrl, { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (json) {
            if (!json) return;
            var atualizou = false;
            if (json.prices && typeof json.prices === 'object') {
              Object.keys(json.prices).forEach(function (k) {
                var p = json.prices[k];
                if (!p) return;
                prices[k.toLowerCase()] = Object.assign({}, prices[k.toLowerCase()] || {}, p);
                atualizou = true;
              });
            } else if (Array.isArray(json.planos)) {
              json.planos.forEach(function (p) {
                var k = String(p.slug || p.codigo || '').toLowerCase();
                if (!k) return;
                prices[k] = Object.assign({}, prices[k] || {}, {
                  slug: k,
                  id_mensal: p.mensal_id || p.id_mensal || p.id || null,
                  id_anual: p.anual_id || p.id_anual || p.id || null,
                  nome: p.nome,
                  subtitulo: p.subtitulo,
                  disponivel_mensal: p.disponivel_mensal !== false,
                  disponivel_anual: p.disponivel_anual !== false,
                  mensal: p.preco_mensal_fmt || (p.preco_mensal != null ? Number(p.preco_mensal).toFixed(2).replace('.', ',') : ''),
                  anual: p.preco_anual_fmt || (p.preco_anual != null ? Number(p.preco_anual).toFixed(2).replace('.', ',') : ''),
                  modulos_qtd: p.modulos_qtd || '',
                  modulos: Array.isArray(p.modulos) ? p.modulos : []
                });
                atualizou = true;
              });
            }
            if (atualizou) {
              aplicarDadosNosCards(currentPeriod);
            }
          })
          .catch(function () {});
      }
    } catch (err) {}

    // 4. Garante estado inicial da aba ativa em 03 · Imaginar
    try {
      var activeTab = document.querySelector('[data-telas-showcase] [data-tela-tab].is-active')
        || document.querySelector('[data-telas-showcase] [data-tela-tab]');
      if (activeTab) {
        ativarTela(activeTab);
      }
    } catch (err) {}

    // 5. Push via AJAX do WordPress neraimob.com.br/blog (modo preview estático)
    try {
      var blogGrid = document.querySelector('#blog-posts[data-ajax-wp]');
      if (blogGrid) {
        var wpApi = blogGrid.getAttribute('data-ajax-wp');
        fetch(wpApi, { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (json) {
            if (!json || !Array.isArray(json.posts) || !json.posts.length) return;
            blogGrid.innerHTML = json.posts.slice(0, 3).map(function (p, idx) {
              var icons = ['◉', '▥', '↗'];
              var visual = p.imagem
                ? '<img src="' + escHtml(p.imagem) + '" alt="' + escHtml(p.titulo || '') + '" loading="lazy">'
                : icons[idx % 3];
              return (
                '<article class="blog-card reveal visible">' +
                  '<div class="blog-visual">' + visual + '</div>' +
                  '<div class="blog-content">' +
                    '<small>' + escHtml(p.categoria || 'Blog nera imob') + (p.data ? ' · ' + escHtml(p.data) : '') + '</small>' +
                    '<h3>' + escHtml(p.titulo || '') + '</h3>' +
                    '<p>' + escHtml(p.resumo || '') + '</p>' +
                    '<a href="' + escHtml(p.link || 'https://neraimob.com.br/blog') + '" target="_blank" rel="noopener">Ler no blog ↗</a>' +
                  '</div>' +
                '</article>'
              );
            }).join('');
          })
          .catch(function () {});
      }
    } catch (err) {}

    // 6. Integração suave quando visualizado em iframe dentro da pré-visualização local
    try {
      if (window.parent && window.parent !== window) {
        document.addEventListener('submit', function (e) {
          var formEl = e.target && e.target.closest ? e.target.closest('form[data-checkout-form]') : null;
          if (!formEl) return;
          e.preventDefault();
          var planoInput = formEl.querySelector('input[name="plano"]');
          var periodoInput = formEl.querySelector('input[name="periodo"]');
          window.parent.postMessage({
            type: 'NERA_NAV',
            area: 'contratar',
            plano: planoInput ? planoInput.value : (formEl.getAttribute('data-checkout-form') || 'inter'),
            ciclo: periodoInput ? periodoInput.value : 'anual'
          }, '*');
        });

        document.addEventListener('click', function (e) {
          var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
          if (!a) return;
          var href = a.getAttribute('href') || '';
          if (href.indexOf('central.neraimob.com.br/contratar') !== -1) {
            e.preventDefault();
            var m = href.match(/plano=([^&]+)/);
            var p = href.match(/periodo=([^&]+)/);
            window.parent.postMessage({
              type: 'NERA_NAV',
              area: 'contratar',
              plano: m ? decodeURIComponent(m[1]) : 'inter',
              ciclo: p ? decodeURIComponent(p[1]) : 'anual'
            }, '*');
          } else if (href.indexOf('central.neraimob.com.br') !== -1) {
            e.preventDefault();
            window.parent.postMessage({ type: 'NERA_NAV', area: 'login' }, '*');
          }
        });
      }
    } catch (err) {}

    // 7. Formulário de contato
    try {
      var form = document.querySelector('#contact-form');
      if (form) {
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          var data = new FormData(form);
          var body = Array.from(data.entries()).map(function (kv) { return kv[0] + ': ' + kv[1]; }).join('\n');
          location.href = 'mailto:?subject=' + encodeURIComponent('NERA IMOB - solicitação de contato') + '&body=' + encodeURIComponent(body);
          var fb = document.querySelector('#form-feedback');
          if (fb) fb.textContent = 'Continue o envio da mensagem no seu aplicativo de e-mail.';
        });
      }
    } catch (err) {}
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
