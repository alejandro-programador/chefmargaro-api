(() => {
  'use strict';

  const officialStore = 'https://theweb.chefmargaro.com';
  // Composiciones documentadas en el menú del carrusel de delivery de Chef Margaro.
  const comboContents = {
    'combo/32': ['50 rolls', 'Ración de camarones de 300 g', 'Ración de ensalada Dinamita de 300 g', 'Refresco de 1,5 L', '4 salsas'],
    'combo/12': ['50 rolls', 'Refresco', '4 salsas'],
    'combo/13': ['40 rolls', '250 g de camarones', 'Refresco de 1,5 L', '3 salsas'],
    'combo/17': ['50 rolls', 'Toppings', 'Refresco', '4 salsas'],
    'combo/18': ['20 rolls', 'Toppings', '2 salsas'],
    'combo/22': ['300 g de pollo crispy', '150 g de papas fritas', '80 g de ensalada coleslaw', '2 salsas (Especial Pollo y Ketchup)'],
    'combo/21': ['600 g de pollo crispy', '300 g de papas fritas', '125 g de ensalada coleslaw', '2 salsas (Especial Pollo y Ketchup)'],
    'combo/20': ['1,2 kg de pollo crispy', '600 g de papas fritas', '250 g de ensalada coleslaw', 'Refresco de 1,5 L', '3 salsas (2 Especial Pollo y 1 Ketchup)']
  };
  const extraDetails = {'extra/39':'300 g','extra/15':'300 g','extra/9':'100 g','extra/8':'300 g','extra/7':'300 g'};

  const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[char]);
  const normalizeId = (value) => String(value ?? '').replace(/^\/+/, '');
  const number = (value) => {
    const match = String(value ?? '').match(/\d+(?:[.,]\d+)?/);
    const result = typeof value === 'number' ? value : Number(match?.[0].replace(',', '.'));
    return Number.isFinite(result) && result >= 0 ? result : 0;
  };
  const money = (value) => `Ref ${number(value).toFixed(2)}`;
  const format = (ctx, value) => escape((ctx.formatMoney || money)(number(value)));
  const quantityOf = (item) => Math.min(99, Math.max(1, Math.floor(number(item.qty ?? item.quantity ?? 1))));
  const productOf = (item) => item.product ?? item;
  const idOf = (item) => normalizeId(productOf(item).path ?? productOf(item).id ?? item.id);
  const keyOf = (item) => item.lineId ?? item.key ?? item.id ?? idOf(item);
  const subtotalOf = (items) => items.reduce((sum, item) => sum + number(productOf(item).price) * quantityOf(item), 0);
  const notesOf = (item) => item.notes ?? item.note ?? '';
  const route = (path) => `#/${path}`;
  const products = () => typeof PRODUCTS !== 'undefined' ? PRODUCTS :
    (typeof catalogProducts !== 'undefined' ? catalogProducts : []);
  const listOf = (value) => Array.isArray(value) ? value : [];
  const branchName = (branch) => typeof branch === 'object' && branch !== null ? branch.name ?? branch.label : branch;
  const findProduct = (id) => products().find((item) => normalizeId(item.path ?? item.id) === normalizeId(id));
  const startingPriceLabel = (item) => {
    const product = productOf(item);
    return [product.priceLabel, product.price, findProduct(idOf(item))?.price].find((price) => /\bdesde\b/i.test(price ?? ''));
  };
  const hasStartingPrice = (item) => Boolean(startingPriceLabel(item));
  const displayPrice = (ctx, item) => {
    const startingPrice = startingPriceLabel(item);
    return startingPrice ? escape(startingPrice) : format(ctx, productOf(item).price);
  };
  const subtotalLabel = (items) => items.some(hasStartingPrice) ? 'Subtotal estimado' : 'Subtotal';
  const totalLabel = (items) => items.some(hasStartingPrice) ? 'Total estimado de productos' : 'Total de productos';

  function link(path, label, extraClass = '') {
    return `<a class="button ${extraClass}" href="${route(path)}" data-route="${path}">${label}</a>`;
  }

  function photo(product, extraClass = '') {
    return ProductPhoto.render(product, {className:extraClass, eager:extraClass === 'product-image'});
  }

  function officialLink(path, label, style = '') {
    const normalized = normalizeId(path);
    const productPath = /^(?:combo|extra)\/\d+$/.test(normalized) ? normalized : '';
    return `<a class="${style}" href="${officialStore}/${productPath}" target="_blank" rel="noopener noreferrer">${label} <span aria-hidden="true">↗</span></a>`;
  }

  function composition(productId) {
    const contents = comboContents[productId];
    if (!Array.isArray(contents)) return extraDetails[productId] ? `<p class="muted detail-description">Porción de ${extraDetails[productId]}</p>` : '';
    return `<div class="combo-contents"><h2>¿Qué incluye?</h2><ul class="combo-contents-list">${contents.map((entry) => `<li>${escape(entry)}</li>`).join('')}</ul></div>`;
  }

  function page(label, heading, copy = '') {
    return `<header class="commerce-head">
      <p class="eyebrow">${label}</p><h1 class="page-title">${heading}</h1>${copy ? `<p class="muted">${copy}</p>` : ''}
    </header>`;
  }

  function empty(label, title, copy) {
    return `<section class="wrap commerce-page commerce-empty">
      ${page(label, title, copy)}${link('menu', 'Ver menú', 'btn-primary')}
    </section>`;
  }

  function detail(id, ctx = {}) {
    const product = typeof id === 'object' && id !== null ? id : findProduct(id);
    if (!product) return empty('Menú', 'Producto no encontrado', 'Vuelve al menú para ver todos los productos disponibles.');
    const productId = normalizeId(product.path ?? product.id);
    const edit = ctx.editItem;
    return `<section class="wrap commerce-page product-detail">
      <a class="breadcrumbs commerce-back" href="${route(edit ? 'carrito' : 'menu')}"><span aria-hidden="true">←</span> ${edit ? 'Volver al carrito' : 'Volver al menú'}</a>
      <div class="detail-grid">
        <div class="detail-photo">${photo(product, 'product-image')}</div>
        <div class="detail-copy">
          ${page(edit ? 'Editar en el carrito' : escape(product.category), escape(product.name))}
          <p class="detail-price">${displayPrice(ctx, product)}</p>
          ${branchName(ctx.branch) ? `<p class="muted detail-branch">Sede: ${escape(branchName(ctx.branch))}</p>` : ''}
          ${product.description ? `<p class="detail-description">${escape(product.description)}</p>` : ''}
          ${composition(productId)}
          <form id="product-config" class="commerce-form" data-commerce-form="product">
            <input type="hidden" name="id" value="${escape(productId)}">
            ${edit ? `<input type="hidden" name="edit-index" value="${edit.index}">` : ''}
            <div class="commerce-field commerce-quantity">
              <label for="product-qty">Cantidad</label>
              <div class="number-control product-quantity-stepper">
                <button class="qty-button" type="button" data-commerce-action="quantity" data-delta="-1" aria-label="Reducir cantidad">−</button>
                <input id="product-qty" name="qty" type="number" inputmode="numeric" min="1" max="99" step="1" value="${edit ? quantityOf(edit) : 1}" required>
                <button class="qty-button" type="button" data-commerce-action="quantity" data-delta="1" aria-label="Aumentar cantidad">+</button>
              </div>
            </div>
            ${Configurator.render(product, edit?.option)}
            <label class="commerce-field" for="product-notes">
              <span>Nota para el producto <small>(opcional)</small></span>
              <textarea id="product-notes" name="notes" rows="2" maxlength="180" placeholder="Ej.: la salsa aparte">${escape(edit?.notes)}</textarea>
            </label>
            <button class="button btn-primary" type="submit">${edit ? 'Guardar cambios' : 'Agregar al carrito'}</button>
          </form>
          <p id="product-added" class="product-added" hidden><a class="button btn-secondary" href="#/carrito">Ver mi pedido</a></p>
          ${officialLink(productId, 'Ver en la tienda oficial', 'button btn-secondary commerce-official-link')}
        </div>
      </div>
    </section>`;
  }

  function line(item, ctx) {
    const product = productOf(item);
    const key = escape(keyOf(item));
    const name = escape(product.name);
    const qty = quantityOf(item);
    const notes = notesOf(item);
    return `<li class="cart-line" data-line-id="${key}">
      <div class="cart-line-photo">${photo(product, 'cart-image')}</div>
      <div class="cart-line-info"><h2>${name}</h2>
        <p>${displayPrice(ctx, item)} por unidad</p>
        ${item.option ? `<p class="cart-option">${escape(Configurator.describe(item.option))}</p>` : ''}
        ${notes ? `<p class="cart-note">Nota: ${escape(notes)}</p>` : ''}
        ${item.review ? `<p class="cart-review-line">${escape(item.review)}</p>` : ''}
        ${findProduct(item.id) ? `<a class="cart-edit" href="#/editar/${item.index}" aria-label="Editar ${name}">Editar</a>` : ''}
      </div>
      <div class="cart-line-controls">
        <div class="number-control quantity-control" role="group" aria-label="Cantidad de ${name}">
          <button class="qty-button" type="button" data-commerce-action="decrease" data-id="${key}" aria-label="Quitar una unidad de ${name}"${qty === 1 ? ' disabled' : ''}>−</button>
          <span class="qty-value">${qty}</span>
          <button class="qty-button" type="button" data-commerce-action="increase" data-id="${key}" aria-label="Agregar una unidad de ${name}"${qty === 99 ? ' disabled' : ''}>+</button>
        </div>
        <button class="cart-remove" type="button" data-commerce-action="remove" data-id="${key}" aria-label="Eliminar ${name} del carrito">Eliminar</button>
      </div>
      <strong class="cart-line-price">${format(ctx, number(product.price) * qty)}</strong>
    </li>`;
  }

  function orderRows(items, ctx) {
    return `<ul class="order-summary-items">${items.map((item) => {
      const product = productOf(item);
      const qty = quantityOf(item);
      return `<li><span>${qty} × ${escape(product.name)}${item.option ? `<small class="cart-option">${escape(Configurator.describe(item.option))}</small>` : ''}</span><strong>${format(ctx, qty * number(product.price))}</strong></li>`;
    }).join('')}</ul>`;
  }

  function suggestionCards(suggestions, ctx) {
    if (!suggestions?.length) return '';
    return `<section class="cart-suggestions" aria-labelledby="cart-suggestions-title">
      <h2 id="cart-suggestions-title" tabindex="-1">Completa tu pedido</h2>
      <div class="cart-suggestion-grid">${suggestions.map(product => {
        const id = idOf(product);
        return `<article class="cart-suggestion">
          <div class="cart-suggestion-photo">${photo(product)}</div>
          <div><h3>${escape(product.name)}</h3><p>${displayPrice(ctx, product)}</p></div>
          ${!Configurator.requires(id)
            ? `<button class="button btn-secondary" type="button" data-commerce-action="suggestion" data-id="${id}" aria-label="Agregar ${escape(product.name)}">Agregar</button>`
            : `<a class="button btn-secondary" href="${route('producto/' + id)}">Ver sabores</a>`}
        </article>`;
      }).join('')}</div>
    </section>`;
  }

  function cart(ctx = {}) {
    const items = listOf(ctx.items ?? ctx.cart);
    if (!items.length) return empty('Tu pedido', 'Tu carrito está vacío', 'Explora el menú y agrega algo que se te antoje.');
    return `<section class="wrap commerce-page cart-page">
      ${page('Tu pedido', 'Carrito', 'Revisa los productos y ajusta las cantidades antes de continuar.')}
      ${ctx.cartBranchReview ? `<p class="commerce-notice" data-branch-review>Sede actualizada a ${escape(branchName(ctx.branch))}. Revisión con el catálogo de referencia.</p>` : ''}
      <div class="commerce-split">
        <div>
          <ul class="cart-list" aria-label="Productos en tu carrito">${items.map((item) => line(item, ctx)).join('')}</ul>
          ${suggestionCards(ctx.suggestions, ctx)}
          <a class="breadcrumbs commerce-back" href="${route('menu')}" data-route="menu"><span aria-hidden="true">←</span> Seguir viendo el menú</a>
        </div>
        <aside class="panel order-summary" aria-label="Resumen del carrito">
          <h2>Resumen</h2>
          ${ctx.totalRolls ? `<p class="muted">${ctx.totalRolls} rolls en tu pedido</p>` : ''}
          <div class="summary-total"><span>${subtotalLabel(items)}</span><strong>${format(ctx, ctx.subtotal ?? subtotalOf(items))}</strong></div>
          <p class="cart-delivery-note muted">El envío se calcula al elegir la ubicación.</p>
          ${ctx.hasBlockedItems ? '<p class="commerce-notice">Edita o retira los artículos marcados para continuar.</p>' : link('pedido', 'Continuar con el pedido', 'btn-primary')}
        </aside>
      </div>
    </section>`;
  }

  function changeQuantity(form, delta) {
    const input = form?.querySelector('input[name="qty"]');
    if (!input || (delta !== 1 && delta !== -1)) return;
    const before = Number.isFinite(input.valueAsNumber) ? Math.trunc(input.valueAsNumber) : 1;
    input.value = String(Math.max(1, Math.min(99, before + delta)));
  }

  const modeName = (order) => ({ delivery: 'Delivery', pickup: 'Retiro' })[order.fulfillment] ?? 'Modo de entrega sin seleccionar';
  const orderId = (order) => escape(order.id ?? order.number ?? '');
  function orderDate(order) {
    const date = new Date(order.createdAt ?? order.date ?? '');
    if (Number.isNaN(date.getTime())) return '';
    return `<time datetime="${date.toISOString()}">${escape(new Intl.DateTimeFormat('es-VE', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Caracas' }).format(date))}</time>`;
  }

  function orderMeta(order) {
    return [modeName(order), escape(branchName(order.branch)), orderDate(order), order.schedule?.label && escape(order.schedule.label)].filter(Boolean).join(' <span aria-hidden="true">·</span> ');
  }

  function confirmation(ctx = {}) {
    const order = ctx.order ?? ctx.lastOrder;
    if (!order) return empty('Tu pedido', 'No hay un pedido reciente', 'Puedes recorrer el menú y simular un pedido.');
    const items = listOf(order.items);
    return `<section class="wrap commerce-page confirmation-page">
      ${page('Pedido de prueba', '¡Pedido simulado!', 'Guardamos el resumen en este navegador. No se envió a Chef Margaro y no hubo ningún cobro.')}
      <div class="panel order-summary confirmation-summary">
        <h2>Pedido ${orderId(order)}</h2><p class="muted order-meta">${orderMeta(order)}</p>
        ${orderRows(items, ctx)}
        ${Number.isFinite(order.deliveryFee) ? `<p class="muted">Envío de prueba · ${format(ctx, order.deliveryFee)}</p>` : ''}
        <div class="summary-total"><span>${Number.isFinite(order.deliveryFee) ? 'Total de prueba' : totalLabel(items)}</span><strong>${format(ctx, order.total ?? subtotalOf(items))}</strong></div>
      </div>
      <div class="commerce-actions">${link('seguimiento/' + encodeURIComponent(order.id), 'Ver seguimiento', 'btn-primary')}${link('pedidos', 'Ver mis pedidos', 'btn-secondary')}${link('menu', 'Volver al menú', 'btn-secondary')}</div>
    </section>`;
  }

  function orders(ctx = {}) {
    const history = listOf(ctx.orders ?? ctx.history);
    if (!history.length) return empty('Historial', 'Aún no tienes pedidos', 'Cuando confirmes un pedido de prueba, podrás consultarlo en este navegador.');
    return `<section class="wrap commerce-page orders-page">
      ${page('Historial', 'Mis pedidos', 'Aquí aparecen los pedidos de prueba de este navegador.')}
      <div class="orders-list">${history.map((order) => {
        const items = listOf(order.items);
        return `<details class="panel history-order">
          <summary><span><strong>Pedido ${orderId(order)}</strong><small class="muted">${orderMeta(order)}</small></span><strong>${format(ctx, order.total ?? subtotalOf(items))}</strong></summary>
          ${orderRows(items, ctx)}
          ${link('seguimiento/' + encodeURIComponent(order.id), 'Ver seguimiento', 'btn-secondary repeat-order')}
          <button type="button" class="button btn-secondary repeat-order" data-commerce-action="repeat" data-id="${orderId(order)}">Repetir pedido</button>
        </details>`;
      }).join('')}</div>
      ${link('menu', 'Volver al menú', 'btn-secondary')}
    </section>`;
  }

  window.Commerce = { detail, cart, confirmation, orders, changeQuantity };
})();
