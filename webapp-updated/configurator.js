(() => {
  'use strict';

  const version = 6;
  const revision = 'florida-1';
  const officialOrigin = 'https://theweb.chefmargaro.com';
  const own = (object, key) => Object.hasOwn(object, key);
  const record = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
  const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[char]);
  const productId = (product) => String(typeof product === 'string' ? product : product?.path ?? product?.id ?? '').replace(/^\/+/, '');
  const choices = (values) => values.map(([id, label]) => ({ id, label }));

  const arm = { id: 'modo', type: 'radio', title: '¿Cómo quieres armar el combo?', label: 'Armado del combo', initial: 'chef',
    choices: choices([['roll', 'Roll por roll'], ['chef', 'Recomendación del chef']]) };
  const sauces = (total) => ({ id: 'salsas', type: 'count', title: 'Elige tus salsas', label: 'Salsas', unit: 'salsas', total,
    choices: choices([['soya', 'SOYA'], ['anguila', 'ANGUILA'], ['fuji', 'FUJI']]) });
  const drink = { id: 'bebida', type: 'radio', title: 'Elige tu bebida', label: 'Bebida',
    choices: choices([
      ['coca-cola', 'COCA COLA 1.5 L'], ['frescolita', 'FRESCOLITA 1.5L'], ['fanta-naranja', 'FANTA NARANJA 1.5L'],
      ['fanta-uva', 'FANTA UVA 1.5L'], ['chinotto', 'CHINOTTO 1,5L'], ['pepsi', 'PEPSI 1.5L'],
      ['golden-kolita', 'GOLDEN KOLITA 1.5L'], ['7up', '7UP 1.5L'], ['golden-manzanita', 'GOLDEN MANZANITA 1.5L'],
      ['golden-naranja', 'GOLDEN NARANJA 1.5L'], ['golden-pina', 'GOLDEN PIÑA 1.5L'], ['fanta-toronja', 'FANTA TORONJA 1.5 L']
    ]) };
  const firstRolls = { id: 'primeros-rolls', type: 'blocked', title: 'TUS PRIMEROS 10 ROLLS',
    fields: ['Textura', 'Rolls', 'Complemento'],
    help: 'Elige solo plátano, solo aguacate o solo proteína.',
    notice: 'No pudimos verificar opciones para estos campos. Continúa en la tienda oficial para revisar el armado por roll.' };
  const toppings = { id: 'toppings', type: 'matrix', title: 'Toppings', label: 'Toppings', total: 5,
    choices: choices([['crunch', 'Topping crunch'], ['dinamita', 'Topping de ensalada dinamita']]) };
  const wasabi = { id: 'acompanamientos', type: 'count', title: 'Elige tus acompañamientos', label: 'Wasabi y jengibre', unit: 'opciones', total: 2,
    choices: choices([['wasabi', 'Wasabi'], ['jengibre', 'Jengibre']]) };
  const flavor = { id: 'sabor', type: 'blocked', title: 'Elige un sabor',
    fields: ['Sabor'], placeholder: 'Elige un sabor', notice: 'No hay sabores disponibles en este momento.' };
  const flavorSchema = { heading: 'Personaliza tu bebida', direct: { total: 1, steps: [flavor] } };

  // Solo estas rutas y opciones se observaron en la tienda de Caracas · La Florida.
  // total refleja pasos visibles en producción; steps conserva únicamente los datos verificados.
  const schemas = {
    'combo/32': { chef: { total: 3, steps: [sauces(4), drink] }, manual: { total: 9, steps: [firstRolls] } },
    'combo/12': { chef: { total: 3, steps: [sauces(4), drink] }, manual: { total: 9, steps: [firstRolls] } },
    'combo/13': { chef: { total: 3, steps: [sauces(3), drink] }, manual: { total: 8, steps: [firstRolls] } },
    'combo/14': { chef: { total: 2, steps: [sauces(3)] }, manual: { total: 7, steps: [firstRolls] } },
    'combo/17': { chef: { total: 4, steps: [toppings, sauces(4), drink] }, manual: { total: 10, steps: [firstRolls] } },
    'combo/15': { manual: { total: 4, steps: [firstRolls] } },
    'combo/16': { manual: { total: 3, steps: [firstRolls] } },
    'combo/18': { manual: { total: 5, steps: [firstRolls] } },
    'combo/19': { manual: { total: 4, steps: [firstRolls] } },
    'combo/20': { direct: { total: 1, steps: [drink] } },
    'extra/17': { heading: 'Personaliza tu extra', direct: { total: 1, steps: [wasabi] } },
    'extra/40': flavorSchema,
    'extra/41': flavorSchema,
    'extra/42': flavorSchema,
    'extra/43': flavorSchema,
    'extra/44': flavorSchema
  };

  const schemaFor = (id) => own(schemas, id) ? schemas[id] : null;
  const requires = (product) => Boolean(schemaFor(productId(product)));
  const defaultValues = (schema) => schema.chef && schema.manual ? { modo: arm.initial } : {};
  function getFlow(schema, values) {
    if (schema.chef && schema.manual) {
      const branch = values.modo === 'roll' ? schema.manual : schema.chef;
      return { total: branch.total, steps: [arm, ...branch.steps] };
    }
    return schema.direct || schema.manual || schema.chef;
  }

  function valueOf(step, input) {
    if (step.type === 'radio') return step.choices.some(choice => choice.id === input) ? input : null;
    if (step.type === 'matrix') {
      return Array.isArray(input) && input.length === step.total &&
        input.every(id => step.choices.some(choice => choice.id === id)) ? input.slice() : null;
    }
    if (step.type !== 'count' || !record(input)) return null;
    if (Object.keys(input).some(key => !step.choices.some(choice => choice.id === key))) return null;
    const validCounts = {};
    let total = 0;
    for (const choice of step.choices) {
      const qty = own(input, choice.id) ? input[choice.id] : 0;
      if (!Number.isInteger(qty) || qty < 0 || qty > step.total) return null;
      if (qty) validCounts[choice.id] = qty;
      total += qty;
    }
    return total === step.total ? validCounts : null;
  }

  function completeValues(schema, raw) {
    if (!record(raw)) return null;
    const flow = getFlow(schema, raw);
    if (flow.steps.length !== flow.total) return null;
    if (Object.keys(raw).some(key => !flow.steps.some(step => step.id === key))) return null;
    const values = {};
    for (const step of flow.steps) {
      const value = valueOf(step, raw[step.id]);
      if (value === null) return null;
      values[step.id] = value;
    }
    return values;
  }

  function decode(option) {
    if (typeof option !== 'string') return null;
    try {
      const result = JSON.parse(option);
      return record(result) && result.v === version && result.rev === revision &&
        typeof result.id === 'string' && record(result.choices) ? result : null;
    } catch { return null; }
  }

  function validated(product, option) {
    const id = productId(product);
    const schema = schemaFor(id);
    const payload = decode(option);
    if (!schema || payload?.id !== id) return null;
    return completeValues(schema, payload.choices);
  }

  function valid(product, option) {
    return requires(product) ? validated(product, option) !== null : !option;
  }

  function encode(id, schema, values) {
    const flow = getFlow(schema, values);
    const selected = Object.fromEntries(flow.steps.filter(step => own(values, step.id)).map(step => [step.id, values[step.id]]));
    const canonical = completeValues(schema, selected);
    return canonical ? JSON.stringify({ v: version, rev: revision, id, choices: canonical }) : '';
  }

  function describe(option) {
    if (typeof option !== 'string' || !option.trim()) return '';
    if (!option.trimStart().startsWith('{')) return option;
    const payload = decode(option);
    const schema = schemaFor(payload?.id);
    if (!schema) return 'Configuración anterior';
    const values = validated(payload.id, option);
    if (!values) return 'Configuración anterior';
    return getFlow(schema, values).steps.map(step => {
      if (step.type === 'radio') {
        const choice = step.choices.find(item => item.id === values[step.id]);
        return step.id === 'modo' ? choice.label : step.label + ': ' + choice.label;
      }
      if (step.type === 'matrix') return step.label + ': ' + values[step.id].map((id, index) =>
        (index + 1) + '. ' + step.choices.find(choice => choice.id === id).label).join(', ');
      return step.label + ': ' + step.choices.filter(choice => values[step.id][choice.id])
        .map(choice => values[step.id][choice.id] + ' × ' + choice.label).join(', ');
    }).join(' · ');
  }

  function labelledRadios(step, selected, key, errorKey) {
    return '<div class="config-choices">' + step.choices.map((choice, index) => {
      const inputId = key + '-' + index;
      return '<label class="config-option" for="' + inputId + '"><input type="radio" id="' + inputId +
        '" name="' + key + '" value="' + choice.id + '"' + (selected === choice.id ? ' checked' : '') +
        ' aria-describedby="' + errorKey + '"><span>' + escape(choice.label) + '</span></label>';
    }).join('') + '</div>';
  }

  function stepControl(step, values, key, id) {
    if (step.type === 'radio') {
      return labelledRadios(step, values[step.id], key, key + '-error');
    }

    if (step.type === 'matrix') {
      return '<p class="config-help">Elige un topping para cada grupo de 10 rolls.</p><div class="config-matrix">' +
        Array.from({length: step.total}, (_, index) =>
          '<fieldset class="config-subgroup" data-config-slot="' + index + '"><legend>Grupo ' + (index + 1) +
          ' · 10 rolls</legend>' + labelledRadios(step, values[step.id]?.[index], key + '-' + index, key + '-error') +
          '</fieldset>').join('') + '</div>';
    }

    if (step.type === 'count') {
      return '<p class="config-quota" aria-live="polite" aria-atomic="true" id="' + key + '-status"></p>' +
        '<div class="config-count-grid">' + step.choices.map((choice, index) => {
          const inputId = key + '-' + index;
          return '<div class="config-count-row"><label for="' + inputId + '">' + escape(choice.label) + '</label>' +
            '<div class="config-counter"><button type="button" data-config-delta="-1" aria-label="Quitar ' + escape(choice.label) + '">−</button>' +
            '<input id="' + inputId + '" type="number" inputmode="numeric" min="0" max="' + step.total +
            '" step="1" value="' + (values[step.id]?.[choice.id] ?? 0) + '" data-config-choice="' + choice.id +
            '" aria-describedby="' + key + '-status ' + key + '-error">' +
            '<button type="button" data-config-delta="1" aria-label="Agregar ' + escape(choice.label) + '">+</button></div></div>';
        }).join('') + '</div>';
    }

    return '<div class="config-locked"><div class="config-locked-fields">' + step.fields.map((field, index) => {
      const inputId = key + '-locked-' + index;
      return '<label for="' + inputId + '">' + escape(field) + '<select disabled id="' + inputId +
        '"><option>' + escape(step.placeholder || 'Sin opciones verificadas') + '</option></select></label>';
    }).join('') + '</div>' + (step.help ? '<p class="config-help">' + escape(step.help) + '</p>' : '') +
      '<div class="config-handoff"><p>' + escape(step.notice) + '</p><a href="' + officialOrigin + '/' + id +
      '" target="_blank" rel="noopener noreferrer">Abrir ficha oficial <span aria-hidden="true">↗</span></a></div></div>';
  }

  function stepView(id, schema, values, index) {
    const flow = getFlow(schema, values);
    const step = flow.steps[index];
    const key = 'config-' + step.id;
    const finalStep = index + 1 === flow.total && step.type !== 'blocked';
    return '<p class="config-progress" data-config-progress>Paso ' + (index + 1) + ' de ' + flow.total + '</p>' +
      '<div class="config-progress-track" aria-hidden="true"><span style="width:' + ((index + 1) / flow.total * 100) + '%"></span></div>' +
      '<fieldset class="config-group config-step" data-config-group="' + step.id + '">' +
      '<legend id="' + key + '-title" class="config-step-title" tabindex="-1">' + escape(step.title) + '</legend>' +
      stepControl(step, values, key, id) +
      '<p class="config-error" id="' + key + '-error" role="status" hidden></p></fieldset>' +
      '<div class="config-navigation">' +
      (index ? '<button class="button btn-secondary" type="button" data-config-move="-1">Anterior</button>' : '') +
      (!finalStep && step.type !== 'blocked' ? '<button class="button btn-primary" type="button" data-config-move="1">Continuar</button>' : '') +
      (finalStep ? '<p class="config-ready" data-config-ready hidden>Configuración lista.</p>' : '') + '</div>';
  }

  function render(product, savedOption = '') {
    const id = productId(product);
    const schema = schemaFor(id);
    if (!schema) return '';
    const restored = validated(id, savedOption);
    const values = restored || defaultValues(schema);
    const index = restored ? getFlow(schema, values).steps.length - 1 : 0;
    const option = restored ? encode(id, schema, values) : '';
    return '<section class="combo-config" data-configurator="' + id + '" aria-labelledby="combo-config-title">' +
      '<header class="config-header"><p class="eyebrow">Hazlo a tu gusto</p><h2 id="combo-config-title">' + escape(schema.heading || 'Arma tu combo') + '</h2></header>' +
      (savedOption && !restored ? '<p class="config-help">Vuelve a elegir las opciones de esta configuración.</p>' : '') +
      '<div data-config-step>' + stepView(id, schema, values, index) + '</div>' +
      '<input type="hidden" name="option" data-config-output value="' + escape(option) + '"></section>';
  }

  function mount(root = document) {
    const node = root.matches?.('[data-configurator]') ? root : root.querySelector('[data-configurator]');
    if (!node || node.dataset.configBound) return;
    const form = node.closest('#product-config');
    const id = node.dataset.configurator;
    const schema = schemaFor(id);
    if (!form || !schema) return;
    node.dataset.configBound = 'true';

    const output = node.querySelector('[data-config-output]');
    const shell = node.querySelector('[data-config-step]');
    const submit = form.querySelector('button[type="submit"], input[type="submit"]');
    const restored = validated(id, output.value);
    const state = { values: restored || defaultValues(schema), index: restored ? getFlow(schema, restored).steps.length - 1 : 0 };
    let attempted = false;

    function currentStep() { return getFlow(schema, state.values).steps[state.index]; }

    function refresh() {
      const step = currentStep();
      const error = shell.querySelector('.config-error');
      let message = '';
      if (step.type === 'radio') {
        state.values[step.id] = shell.querySelector('input[type="radio"]:checked')?.value ?? '';
        if (valueOf(step, state.values[step.id]) === null) message = 'Selecciona una opción para continuar.';
      } else if (step.type === 'matrix') {
        state.values[step.id] = [...shell.querySelectorAll('[data-config-slot]')]
          .map(slot => slot.querySelector('input:checked')?.value ?? '');
        if (valueOf(step, state.values[step.id]) === null) message = 'Selecciona un topping para cada grupo.';
      } else if (step.type === 'count') {
        const inputs = [...shell.querySelectorAll('[data-config-choice]')];
        const quantities = Object.fromEntries(inputs.map(input => [input.dataset.configChoice, input.valueAsNumber]));
        const invalid = inputs.some(input => !Number.isInteger(input.valueAsNumber) || input.valueAsNumber < 0 || input.valueAsNumber > step.total);
        const total = Object.values(quantities).reduce((sum, qty) => sum + (Number.isFinite(qty) ? qty : 0), 0);
        state.values[step.id] = quantities;
        const status = shell.querySelector('.config-quota');
        const count = total + ' de ' + step.total + ' ' + step.unit;
        if (status.textContent !== count) status.textContent = count;
        status.dataset.complete = String(total === step.total && !invalid);
        for (const input of inputs) {
          const qty = Number.isFinite(input.valueAsNumber) ? input.valueAsNumber : 0;
          const [less, more] = input.parentElement.querySelectorAll('button');
          less.setAttribute('aria-disabled', String(qty < 1));
          more.setAttribute('aria-disabled', String(qty >= step.total || total >= step.total));
        }
        if (invalid) message = 'Revisa las cantidades de esta selección.';
        else if (total !== step.total) message = (total < step.total ? 'Completa la selección de ' : 'Reduce la selección a ') + step.total + ' ' + step.unit + '.';
      } else {
        message = 'Consulta la selección en la tienda oficial.';
      }

      const flow = getFlow(schema, state.values);
      const position = 'Paso ' + (state.index + 1) + ' de ' + flow.total;
      const marker = shell.querySelector('[data-config-progress]');
      if (marker.textContent !== position) marker.textContent = position;
      shell.querySelector('.config-progress-track span').style.width = ((state.index + 1) / flow.total * 100) + '%';
      const finalStep = state.index + 1 === flow.total && step.type !== 'blocked';
      output.value = finalStep ? encode(id, schema, state.values) : '';
      if (submit) submit.hidden = !finalStep;
      const ready = shell.querySelector('[data-config-ready]');
      if (ready) ready.hidden = !output.value;
      error.hidden = !(attempted && message && step.type !== 'blocked');
      if (!error.hidden && error.textContent !== message) error.textContent = message;
      return message === '';
    }

    function paint(shouldFocus = false) {
      shell.innerHTML = stepView(id, schema, state.values, state.index);
      attempted = false;
      refresh();
      if (shouldFocus) shell.querySelector('legend')?.focus();
    }

    node.addEventListener('input', refresh);
    node.addEventListener('change', refresh);
    node.addEventListener('click', (event) => {
      const delta = event.target.closest('[data-config-delta]');
      if (delta) {
        if (delta.getAttribute('aria-disabled') === 'true') return;
        const input = delta.parentElement.querySelector('input');
        const current = Number.isFinite(input.valueAsNumber) ? input.valueAsNumber : 0;
        input.value = String(Math.max(0, Math.min(Number(input.max), current + Number(delta.dataset.configDelta))));
        refresh();
        return;
      }
      const move = event.target.closest('[data-config-move]');
      if (!move) return;
      const amount = Number(move.dataset.configMove);
      if (amount === 1) {
        attempted = true;
        if (!refresh()) {
          shell.querySelector('input:not(:disabled)')?.focus();
          return;
        }
      }
      const next = state.index + amount;
      if (next < 0 || next >= getFlow(schema, state.values).steps.length) return;
      state.index = next;
      paint(true);
    });
    form.addEventListener('submit', (event) => {
      attempted = true;
      if (refresh() && valid(id, output.value)) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      if (!output.value && currentStep().type !== 'blocked') shell.querySelector('input:not(:disabled)')?.focus();
    }, true);
    paint();
  }

  window.Configurator = { render, mount, requires, valid, describe };
})();
