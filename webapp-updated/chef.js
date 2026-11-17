(() => {
  'use strict';

  const ingredients = [
    { id: 'cangrejo', name: 'Cangrejo', x: 27.5, y: 41, description: 'Se distingue por su centro rosado y le da un sabor suave al relleno.' },
    { id: 'aguacate', name: 'Aguacate', x: 26, y: 62.8, description: 'El toque verde y cremoso que acompaña al camarón y al cangrejo.' },
    { id: 'queso-crema', name: 'Queso crema', x: 41.9, y: 55, description: 'Una capa suave y cremosa entre los ingredientes del centro.' },
    { id: 'arroz', name: 'Arroz', x: 48.6, y: 17.6, description: 'Los granos blancos rodean el relleno y le dan forma a cada pieza.' },
    { id: 'camaron', name: 'Camarón', x: 66.2, y: 45.2, description: 'El bocado de camarón que comparte el centro del roll con el cangrejo.' },
    { id: 'cebollin', name: 'Cebollín', x: 81.5, y: 34.1, description: 'Un toque fresco y aromático que se asoma entre el relleno.' }
  ];
  const indexOf = (ingredient) => ingredients.indexOf(ingredient) + 1;
  const buttonInfo = (ingredient) =>
    ' aria-pressed="' + String(ingredient === ingredients[0]) + '"' +
    ' aria-controls="chef-active-state" aria-describedby="chef-desc-' + ingredient.id + '"';

  function render(options = {}) {
    const title = options.standalone ? 'h1' : 'h2';
    const first = ingredients[0];
    const dots = ingredients.map((ingredient) =>
      '<button type="button" class="chef-hotspot' + (ingredient === first ? ' is-active' : '') +
      '" data-chef-hotspot="' + ingredient.id + '" style="--chef-x:' + ingredient.x + '%;--chef-y:' + ingredient.y + '%"' +
      ' data-label="' + ingredient.name + '" aria-label="' + ingredient.name + '"' + buttonInfo(ingredient) + '>' +
      '<span aria-hidden="true">' + indexOf(ingredient) + '</span></button>').join('');
    const list = ingredients.map((ingredient) =>
      '<li><button type="button" class="chef-option' + (ingredient === first ? ' is-active' : '') + '" data-chef-ingredient="' +
      ingredient.id + '"' + buttonInfo(ingredient) + '><span aria-hidden="true">' + indexOf(ingredient) +
      '</span>' + ingredient.name + '</button></li>').join('');
    const descriptions = ingredients.map((ingredient) =>
      '<span id="chef-desc-' + ingredient.id + '">' + ingredient.description + '</span>').join('');

    return '<section class="chef-recommendation" id="recomendacion" aria-labelledby="chef-roll-title">' +
      '<div class="wrap chef-layout">' +
        '<header class="chef-intro"><p class="eyebrow chef-kicker">Recomendación del chef</p>' +
          '<' + title + ' id="chef-roll-title">Conoce el <em>roll mixto</em></' + title + '>' +
          '<p class="chef-pair">Camarón <span aria-hidden="true">+</span><span class="chef-sr-only"> y </span> cangrejo</p>' +
          '<p class="chef-help" id="chef-roll-help">Pasa el cursor o toca un punto para descubrir qué lleva el roll.</p>' +
        '</header>' +
        '<figure class="chef-figure" aria-describedby="chef-roll-help">' +
          '<div class="chef-stage"><div class="chef-stage-print" aria-hidden="true"></div>' +
            '<div class="chef-roll-image"><img src="assets/roll-mixto.png" alt="Corte del roll mixto de camarón y cangrejo" width="1080" height="1080" decoding="async" loading="lazy">' + dots + '</div>' +
          '</div>' +
          '<figcaption>Roll mixto <span aria-hidden="true">/</span> Camarón y cangrejo</figcaption>' +
        '</figure>' +
        '<div class="chef-ingredient-panel">' +
          '<div class="chef-active" id="chef-active-state">' +
            '<span class="chef-active-index" aria-hidden="true">01</span>' +
            '<div><h3 class="chef-active-title">' + first.name + '</h3>' +
              '<p class="chef-active-description">' + first.description + '</p></div>' +
          '</div>' +
          '<ul class="chef-ingredients" aria-label="Ingredientes del roll mixto">' + list + '</ul>' +
          '<span class="chef-sr-only">' + descriptions + '</span>' +
          '<span class="chef-sr-only chef-active-announcement" role="status"></span>' +
        '</div>' +
      '</div>' +
    '</section>';
  }

  function init(root = document) {
    const section = root.matches?.('#recomendacion') ? root : root.querySelector('#recomendacion');
    if (!section || section.dataset.chefBound) return;
    section.dataset.chefBound = 'true';

    const selector = '[data-chef-hotspot], [data-chef-ingredient]';
    const controls = Array.from(section.querySelectorAll(selector));
    const title = section.querySelector('.chef-active-title');
    const description = section.querySelector('.chef-active-description');
    const index = section.querySelector('.chef-active-index');
    const announcement = section.querySelector('.chef-active-announcement');
    const getId = (control) => control?.dataset.chefHotspot ?? control?.dataset.chefIngredient;
    const controlFor = (target) => target?.closest?.(selector);
    let pinned = ingredients[0].id;
    let hovering;
    let focused;

    function update(announce = false) {
      const active = ingredients.find((ingredient) => ingredient.id === (hovering || focused || pinned)) || ingredients[0];
      title.textContent = active.name;
      description.textContent = active.description;
      index.textContent = String(indexOf(active)).padStart(2, '0');
      controls.forEach((control) => {
        const id = getId(control);
        control.classList.toggle('is-active', id === active.id);
        control.setAttribute('aria-pressed', String(id === pinned));
      });
      if (announce) announcement.textContent = 'Ingrediente seleccionado: ' + active.name + '. ' + active.description;
    }

    section.addEventListener('pointerover', (event) => {
      if (event.pointerType === 'touch') return;
      const id = getId(controlFor(event.target));
      if (!id || id === hovering) return;
      hovering = id;
      update();
    });
    section.addEventListener('pointerout', (event) => {
      if (event.pointerType === 'touch' || !getId(controlFor(event.target))) return;
      const next = controlFor(event.relatedTarget);
      hovering = next && section.contains(next) ? getId(next) : undefined;
      update();
    });
    section.addEventListener('focusin', (event) => {
      const id = getId(controlFor(event.target));
      if (!id) return;
      hovering = undefined;
      focused = id;
      update();
    });
    section.addEventListener('focusout', (event) => {
      if (!getId(controlFor(event.target))) return;
      const next = controlFor(event.relatedTarget);
      focused = next && section.contains(next) ? getId(next) : undefined;
      update();
    });
    section.addEventListener('click', (event) => {
      const id = getId(controlFor(event.target));
      if (!id) return;
      pinned = id;
      hovering = undefined;
      focused = undefined;
      update(true);
    });
    section.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || !getId(controlFor(event.target)) || (!hovering && !focused)) return;
      hovering = undefined;
      focused = undefined;
      update();
    });
  }

  window.ChefRoll = { render, init };
})();
