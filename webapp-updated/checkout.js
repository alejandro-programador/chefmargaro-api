(() => {
  'use strict';

  const steps = ['Datos del cliente', 'Datos de entrega', 'Datos del pago'];
  const paymentMethods = [
    {id: 'cash', name: 'Efectivo'},
    {id: 'transfer', name: 'Transferencia bancaria'},
    {id: 'mobile', name: 'Pago móvil'}
  ];
  const center = {x: 48, y: 50};
  const zones = [
    {id: 'near', name: 'Zona cercana', address: 'Calle de ejemplo 1', x: 57, y: 52},
    {id: 'far', name: 'Zona ampliada', address: 'Avenida de ejemplo 2', x: 76, y: 65},
    {id: 'outside', name: 'Fuera de zona', address: 'Sector de ejemplo 3', x: 90, y: 22}
  ];
  const customerFields = [
    {key: 'name', label: 'Nombre completo', type: 'text', max: 80, example: 'Ej.: Ana Pérez'},
    {key: 'email', label: 'Correo electrónico', type: 'email', max: 120, example: 'Ej.: ana@example.com'},
    {key: 'phone', label: 'Teléfono / WhatsApp', type: 'tel', max: 24, example: 'Ej.: 0400 000 0000'},
    {key: 'document', label: 'Cédula', type: 'text', max: 20, example: 'Ej.: V-00000000'}
  ];
  const scheduleTimeZone = 'America/Caracas';
  const businessDate = new Intl.DateTimeFormat('en', {
    timeZone: scheduleTimeZone, year: 'numeric', month: '2-digit', day: '2-digit'
  });
  const scheduleDate = new Intl.DateTimeFormat('es-VE', {timeZone: 'UTC', day: 'numeric', month: 'long', year: 'numeric'});
  const scheduleOptionDate = new Intl.DateTimeFormat('es-VE', {timeZone: 'UTC', day: 'numeric', month: 'short'});
  const exampleWindows = [
    {days: 1, start: '12:00', end: '13:00', time: '12:00 p. m. a 1:00 p. m.'},
    {days: 1, start: '18:00', end: '19:00', time: '6:00 p. m. a 7:00 p. m.'},
    {days: 2, start: '12:00', end: '13:00', time: '12:00 p. m. a 1:00 p. m.'}
  ];

  let draft;
  let latestContext;

  const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[char]);
  const branchKey = branch => branch?.id ?? branch?.name ?? branch ?? null;
  const branchLabel = branch => typeof branch === 'object' && branch
    ? [branch.city !== branch.name ? branch.city : '', branch.name].filter(Boolean).join(' · ')
    : branch || 'Sede seleccionada';
  const itemsOf = ctx => Array.isArray(ctx.items) ? ctx.items : [];
  const pricing = item => item.product ?? item;
  const quantity = item => Math.max(1, Number(item.qty ?? item.quantity) || 1);
  const cents = item => Math.round((Number(String(pricing(item).price ?? '').match(/\d+(?:[.,]\d+)?/)?.[0]?.replace(',', '.')) || 0) * 100);
  const subtotal = ctx => itemsOf(ctx).reduce((sum, item) => sum + cents(item) * quantity(item), 0) / 100;
  const format = (ctx, value) => escape(ctx.formatMoney?.(value) ?? `Ref ${value.toFixed(2)}`);
  const estimated = ctx => itemsOf(ctx).some(item => /\bdesde\b/i.test(pricing(item).priceLabel ?? pricing(item).price ?? ''));
  const emptyPayment = () => ({method: '', reference: '', receipt: false});

  function scheduleWindows() {
    const parts = Object.fromEntries(businessDate.formatToParts(new Date()).map(({type, value}) => [type, Number(value)]));
    return exampleWindows.map(({days, start, end, time}) => {
      const date = new Date(Date.UTC(parts.year, parts.month - 1, parts.day + days));
      return {date: date.toISOString().slice(0, 10), start, end, timeZone: scheduleTimeZone, label: `${scheduleDate.format(date)} · ${time}`};
    });
  }

  const windowKey = ({date, start}) => `${date}T${start}`;
  function getSchedule() {
    if (draft.timing !== 'scheduled') return null;
    return scheduleWindows().find(window => windowKey(window) === draft.slot) ?? null;
  }

  function initialize(ctx) {
    const selectedBranch = branchKey(ctx.branch);
    if (!draft) {
      draft = {
        branch: selectedBranch, step: 0, fulfillment: 'delivery', customer: {}, pin: null, reference: '',
        timing: 'asap', slot: '', payment: emptyPayment()
      };
    } else if (draft.branch !== selectedBranch) {
      draft.branch = selectedBranch;
      draft.pin = null;
      draft.slot = '';
      draft.payment = emptyPayment();
      draft.step = Math.min(draft.step, 1);
    }
    if (draft.step === 2 && draft.timing === 'scheduled' && !getSchedule()) draft.step = 1;
  }

  function coverage() {
    if (draft.fulfillment === 'pickup') return {fee: 0, message: 'Retiro en sede, sin envío.'};
    if (!draft.pin) return {fee: null, message: 'Selecciona una dirección en el mapa para revisar la cobertura.'};

    const distance = Math.hypot(draft.pin.x - center.x, draft.pin.y - center.y);
    if (distance <= 24) return {fee: 1.5, message: 'Dentro de la cobertura de ejemplo · Zona cercana.'};
    if (distance <= 39) return {fee: 3, message: 'Dentro de la cobertura de ejemplo · Zona ampliada.'};
    return {fee: null, message: 'Fuera de la cobertura de ejemplo. Prueba otra zona o elige Pickup.'};
  }

  function coverageLabel(ctx, {fee, message}) {
    if (fee === null || fee === 0) return message;
    return `${message} Envío de prueba ${ctx.formatMoney?.(fee) ?? `Ref ${fee.toFixed(2)}`}.`;
  }

  function customerStep() {
    return `<div class="v5-field-grid">${customerFields.map(({key, label, type, max, example}) => `
      <label class="commerce-field" for="v5-customer-${key}">
        <span>${label}</span>
        <input id="v5-customer-${key}" name="${key}" type="${type}" maxlength="${max}" placeholder="${example}" value="${escape(draft.customer[key])}" required>
      </label>`).join('')}</div>`;
  }

  function deliveryStep() {
    const pickup = draft.fulfillment === 'pickup';
    const {pin} = draft;
    return `<fieldset class="v5-methods">
      <legend>Método de entrega</legend>
      <label><input type="radio" name="fulfillment" value="delivery"${pickup ? '' : ' checked'}><span><strong>Delivery</strong><small>A la dirección elegida</small></span></label>
      <label><input type="radio" name="fulfillment" value="pickup"${pickup ? ' checked' : ''}><span><strong>Pickup</strong><small>Retiro en la sede</small></span></label>
    </fieldset>
    <div class="v5-delivery-fields" data-v5-delivery${pickup ? ' hidden' : ''}>
      <h3>Dirección de entrega</h3>
      <p class="muted">Toca el mapa o elige una dirección ficticia. Las zonas y tarifas de este mapa son de prueba.</p>
      <div class="v5-map" data-v5-map aria-hidden="true">
        <span class="v5-map-center">Sede</span>
        <span class="v5-map-pin" data-v5-pin${pin ? ` style="--pin-x:${pin.x}%;--pin-y:${pin.y}%"` : ' hidden'}></span>
      </div>
      <div class="v5-map-presets" role="group" aria-label="Direcciones de prueba en el mapa">${zones.map(zone => `
        <button type="button" data-v5-zone="${zone.id}" aria-pressed="${String(pin?.id === zone.id)}">${zone.name}</button>`).join('')}
      </div>
      <p class="v5-selected-address" data-v5-address${pin ? '' : ' hidden'}>${escape(pin?.address)}</p>
      <p class="v5-coverage" data-v5-coverage role="status" tabindex="-1">${escape(coverageLabel(latestContext, coverage()))}</p>
      <label class="commerce-field" for="v5-reference">
        <span>Punto de referencia <small>(opcional)</small></span>
        <input id="v5-reference" name="reference" maxlength="180" placeholder="Ej.: frente a la entrada principal" value="${escape(draft.reference)}">
      </label>
    </div>
    <p class="v5-pickup-note" data-v5-pickup${pickup ? '' : ' hidden'}>Retiro en <strong>${escape(branchLabel(latestContext.branch))}</strong>.</p>
    ${timingFields()}`;
  }

  function timingFields() {
    const scheduled = draft.timing === 'scheduled';
    return `<section class="v6-timing" aria-labelledby="v6-timing-title">
      <fieldset class="v5-methods">
        <legend id="v6-timing-title">¿Cuándo quieres tu pedido?</legend>
        <label><input type="radio" name="timing" value="asap"${scheduled ? '' : ' checked'}><span><strong>Lo antes posible</strong></span></label>
        <label><input type="radio" name="timing" value="scheduled"${scheduled ? ' checked' : ''}><span><strong>Programar</strong></span></label>
      </fieldset>
      <div class="v6-schedule-field" data-v6-schedule-field${scheduled ? '' : ' hidden'}>
        <label class="commerce-field" for="v6-schedule-window">
          <span>Horario de ejemplo</span>
          <select id="v6-schedule-window" name="schedule" aria-describedby="v6-schedule-help"${scheduled ? ' required' : ' disabled'}>
            <option value="">Elige un horario</option>
            ${scheduleWindows().map(window => {
              const key = windowKey(window);
              const date = scheduleOptionDate.format(new Date(`${window.date}T00:00:00Z`));
              return `<option value="${key}"${key === draft.slot ? ' selected' : ''}>${escape(`${date} · ${window.start} a ${window.end}`)}</option>`;
            }).join('')}
          </select>
        </label>
        <p class="muted" id="v6-schedule-help">Horarios ficticios en hora de Venezuela. La selección solo aplica a este pedido de prueba.</p>
      </div>
    </section>`;
  }

  function paymentFields() {
    const {method, reference, receipt} = draft.payment;
    if (!method) return '';
    const cash = method === 'cash';
    const transfer = cash ? '' : `<div class="v5-banking-example">
      <h3>Datos bancarios de ejemplo</h3>
      <dl><div><dt>Banco</dt><dd>Banco de demostración</dd></div>
      <div><dt>Titular</dt><dd>Cuenta ficticia</dd></div>
      <div><dt>Sede</dt><dd>${escape(branchLabel(latestContext.branch))}</dd></div></dl>
    </div>`;
    return `<div class="v5-payment-tip"><p><strong>Moneda:</strong> Bs</p><p class="muted">Consulta la tasa de cambio vigente en la tienda oficial.</p></div>
    ${transfer}
    ${method === 'mobile' ? `<label class="commerce-field" for="v5-payment-reference">
      <span>Referencia de prueba</span>
      <input id="v5-payment-reference" name="payment-reference" type="text" inputmode="numeric" pattern="[0-9]{6,12}" maxlength="12" title="Entre 6 y 12 dígitos" placeholder="Ej.: 000000" value="${escape(reference)}" required>
    </label>` : ''}
    <div class="v5-receipt">
      <button class="button btn-secondary" type="button" data-v5-receipt>${receiptButtonLabel()}</button>
      <span data-v5-receipt-label role="status">${receipt ? receiptName() : ''}</span>
    </div>`;
  }

  function receiptButtonLabel() {
    if (draft.payment.receipt) return 'Quitar imagen de ejemplo';
    return draft.payment.method === 'cash' ? 'Adjuntar imagen de un billete de ejemplo' : 'Adjuntar comprobante de ejemplo';
  }

  function receiptName() {
    return draft.payment.method === 'cash' ? 'billete-ejemplo.png' : 'comprobante-ejemplo.png';
  }

  function paymentStep() {
    const schedule = getSchedule();
    return `<div class="v5-payment-summary">
      <p><strong>${draft.fulfillment === 'pickup' ? 'Retiro en sede' : 'Delivery de prueba'}</strong></p>
      <p>${escape(draft.fulfillment === 'pickup' ? branchLabel(latestContext.branch) : draft.pin?.address)}</p>
      <p class="v6-schedule-recap"><strong>${schedule ? 'Horario programado de ejemplo' : 'Cuándo'}</strong><span>${escape(schedule?.label ?? 'Lo antes posible')}</span></p>
      <p class="muted">Selecciona cómo probarías el pago. Usa referencias ficticias.</p>
    </div>
    <fieldset class="v5-methods v5-payment-methods">
      <legend>Método de pago</legend>
      ${paymentMethods.map(({id, name}) => `<label><input type="radio" name="payment" value="${id}"${draft.payment.method === id ? ' checked' : ''} required><span><strong>${name}</strong></span></label>`).join('')}
    </fieldset>
    <div class="v5-payment-fields" data-v5-payment-fields>${paymentFields()}</div>`;
  }

  function summary(ctx, inline = false) {
    const {fee} = coverage();
    const isEstimated = estimated(ctx);
    const layoutClass = inline ? ' v6-inline-summary' : draft.step === 2 ? ' v6-sidebar-summary' : '';
    const title = inline ? 'v6-inline-summary-title' : 'v5-summary-title';
    return `<aside class="panel v5-summary${layoutClass}" aria-labelledby="${title}">
      <h2 id="${title}">Resumen del pedido</h2>
      <p class="muted v5-summary-branch">${escape(branchLabel(ctx.branch))}</p>
      <ul class="order-summary-items">${itemsOf(ctx).map(item => `
        <li><span>${quantity(item)} × ${escape(pricing(item).name)}${item.option ? `<small class="cart-option">${escape(Configurator.describe(item.option))}</small>` : ''}</span><strong>${format(ctx, quantity(item) * cents(item) / 100)}</strong></li>`).join('')}</ul>
      <dl class="v5-summary-amounts">
        <div><dt>${isEstimated ? 'Subtotal estimado' : 'Subtotal'}</dt><dd>${format(ctx, subtotal(ctx))}</dd></div>
        <div><dt>Envío de prueba</dt><dd data-v5-fee>${fee === null ? 'Por calcular' : format(ctx, fee)}</dd></div>
        <div class="v5-summary-total"><dt>Total estimado</dt><dd data-v5-total>${fee === null ? 'Pendiente de envío' : format(ctx, subtotal(ctx) + fee)}</dd></div>
      </dl>
    </aside>`;
  }

  function content(ctx) {
    const step = draft.step;
    return `<ol class="v5-steps" aria-label="Pasos del pedido">${steps.map((label, index) => `
      <li${index === step ? ' aria-current="step"' : ''} class="${index < step ? 'v5-step-done' : ''}"><span aria-hidden="true">${index + 1}</span>${label}</li>`).join('')}
    </ol>
    <div class="v5-layout">
      <form id="v5-checkout-step-${step + 1}" data-v5-form class="panel v5-form" aria-describedby="v5-checkout-demo" autocomplete="off">
        <h2 id="v5-checkout-step-title" tabindex="-1">${steps[step]}</h2>
        ${[customerStep, deliveryStep, paymentStep][step]()}
        ${step === 2 ? summary(ctx, true) : ''}
        <div class="v5-actions">
          ${step > 0 ? '<button type="button" class="button btn-secondary" data-v5-back>Atrás</button>' : ''}
          <button class="button btn-primary" type="submit">${step === 2 ? 'Confirmar pedido de prueba' : 'Continuar'}</button>
        </div>
      </form>
      ${summary(ctx)}
    </div>`;
  }

  function render(ctx = {}) {
    const empty = !itemsOf(ctx).length;
    if (empty) {
      draft = undefined;
      return `<section class="wrap commerce-page commerce-empty"><p class="eyebrow">Tu pedido</p><h1>Aún no hay productos para pedir</h1><a class="button btn-primary" href="#/menu">Ver menú</a></section>`;
    }
    latestContext = ctx;
    initialize(ctx);
    return `<section class="wrap commerce-page checkout-v5" id="checkout-v5">
      <a class="breadcrumbs commerce-back" href="#/carrito"><span aria-hidden="true">←</span> Volver al carrito</a>
      <header class="commerce-head"><p class="eyebrow">Tu pedido</p><h1 class="page-title">Completa tu pedido</h1></header>
      <p class="commerce-notice" id="v5-checkout-demo">Modo de prueba. Usa datos ficticios. El formulario no se envía ni se guardan tus datos de contacto.</p>
      <div data-v5-content>${content(ctx)}</div>
    </section>`;
  }

  function mount(main, {onComplete} = {}) {
    const root = main.querySelector('#checkout-v5');
    if (!root || root.dataset.bound) return;
    root.dataset.bound = 'true';
    const ctx = latestContext;
    const get = selector => root.querySelector(selector);

    function showStep(step) {
      draft.step = step;
      get('[data-v5-content]').innerHTML = content(ctx);
      get('#v5-checkout-step-title').focus();
    }

    function refreshDelivery() {
      const isPickup = draft.fulfillment === 'pickup';
      const {pin} = draft;
      const result = coverage();
      const {fee} = result;
      const mapPin = get('[data-v5-pin]');
      const address = get('[data-v5-address]');
      get('[data-v5-delivery]').hidden = isPickup;
      get('[data-v5-pickup]').hidden = !isPickup;
      mapPin.hidden = !pin;
      address.hidden = !pin;
      address.textContent = pin?.address || '';
      if (pin) {
        mapPin.style.setProperty('--pin-x', `${pin.x}%`);
        mapPin.style.setProperty('--pin-y', `${pin.y}%`);
      }
      root.querySelectorAll('[data-v5-zone]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.v5Zone === pin?.id)));
      const status = get('[data-v5-coverage]');
      status.textContent = coverageLabel(ctx, result);
      status.dataset.outside = String(Boolean(pin && fee === null));
      get('[data-v5-fee]').textContent = fee === null ? 'Por calcular' : ctx.formatMoney?.(fee) ?? `Ref ${fee.toFixed(2)}`;
      const total = subtotal(ctx) + (fee ?? 0);
      get('[data-v5-total]').textContent = fee === null ? 'Pendiente de envío' : ctx.formatMoney?.(total) ?? `Ref ${total.toFixed(2)}`;
    }

    root.addEventListener('input', event => {
      const field = event.target;
      if (draft.step === 0 && customerFields.some(({key}) => key === field.name)) draft.customer[field.name] = field.value;
      if (field.name === 'reference') draft.reference = field.value;
      if (field.name === 'payment-reference') draft.payment.reference = field.value;
    });

    root.addEventListener('change', event => {
      if (event.target.name === 'fulfillment') {
        draft.fulfillment = event.target.value;
        draft.payment = emptyPayment();
        refreshDelivery();
      }
      if (event.target.name === 'payment') {
        draft.payment = {method: event.target.value, reference: '', receipt: false};
        get('[data-v5-payment-fields]').innerHTML = paymentFields();
      }
      if (event.target.name === 'timing') {
        draft.timing = event.target.value;
        draft.payment = emptyPayment();
        const select = get('[name=schedule]');
        const scheduled = draft.timing === 'scheduled';
        get('[data-v6-schedule-field]').hidden = !scheduled;
        select.disabled = !scheduled;
        select.required = scheduled;
      }
      if (event.target.name === 'schedule') {
        draft.slot = event.target.value;
        draft.payment = emptyPayment();
      }
    });

    root.addEventListener('click', event => {
      if (event.target.closest('[data-v5-back]')) {
        showStep(draft.step - 1);
        return;
      }
      const receipt = event.target.closest('[data-v5-receipt]');
      if (receipt) {
        draft.payment.receipt = !draft.payment.receipt;
        receipt.textContent = receiptButtonLabel();
        get('[data-v5-receipt-label]').textContent = draft.payment.receipt ? receiptName() : '';
        return;
      }
      const zoneId = event.target.closest('[data-v5-zone]')?.dataset.v5Zone;
      const map = event.target.closest('[data-v5-map]');
      if (zoneId) draft.pin = zones.find(zone => zone.id === zoneId);
      else if (map) {
        const box = map.getBoundingClientRect();
        draft.pin = {
          x: Math.max(2, Math.min(98, (event.clientX - box.left) / box.width * 100)),
          y: Math.max(3, Math.min(97, (event.clientY - box.top) / box.height * 100)),
          address: 'Ubicación ficticia del pin'
        };
      } else return;
      draft.payment = emptyPayment();
      refreshDelivery();
    });

    root.addEventListener('submit', event => {
      if (!event.target.matches('[data-v5-form]')) return;
      event.preventDefault();
      if (draft.step === 0) {
        draft.customer = Object.fromEntries(new FormData(event.target));
        showStep(1);
        return;
      }
      const deliveryFee = coverage().fee;
      if (deliveryFee === null) {
        refreshDelivery();
        get('[data-v5-coverage]').focus();
        return;
      }
      const schedule = getSchedule();
      if (draft.timing === 'scheduled' && !schedule) {
        draft.slot = '';
        showStep(1);
        get('[name=schedule]').reportValidity();
        return;
      }
      if (draft.step === 1) {
        showStep(2);
        return;
      }
      if (typeof onComplete !== 'function') return;
      const fulfillment = draft.fulfillment;
      draft = undefined;
      onComplete(schedule ? {fulfillment, deliveryFee, schedule} : {fulfillment, deliveryFee});
    });
  }

  window.CheckoutV5 = {render, mount};
})();
