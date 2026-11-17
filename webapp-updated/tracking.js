(function () {
  "use strict";

  const startingSteps = [
    { title: "Recibido", description: "El pedido quedó registrado." },
    { title: "En preparación", description: "La cocina está preparando tu pedido." }
  ];

  const pickupSteps = [
    { title: "Listo para retirar", description: "Tu pedido está listo para buscar en la sede." },
    { title: "Retirado", description: "El pedido se retiró en la sede." }
  ];

  const deliverySteps = [
    { title: "En camino", description: "El pedido salió de la sede." },
    { title: "Entregado", description: "El pedido llegó a su destino." }
  ];

  const escape = (value) => String(value ?? "").replace(/[&<>"']/g, (char) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;"
  })[char]);

  function readProgress(order) {
    const progress = Number(order.progress);
    return Number.isInteger(progress) && progress >= 0 && progress < 4 ? progress : 0;
  }

  function timeline(steps, progress) {
    return '<ol class="tracking-timeline" aria-label="Estados del pedido">' + steps.map((step, index) => {
      const phase = index < progress ? "complete" : index === progress ? "current" : "pending";
      return '<li class="tracking-milestone tracking-milestone--' + phase + '"' +
        (phase === "current" ? ' aria-current="step"' : "") +
        '><span class="tracking-marker" aria-hidden="true">' + (phase === "complete" ? "✓" : index + 1) +
        '</span><span class="tracking-step-name">' + step.title + '</span></li>';
    }).join("") + '</ol>';
  }

  function render(order, formatMoney = (amount) => "Ref " + Number(amount).toFixed(2)) {
    if (!order || !order.id) {
      return '<section class="wrap commerce-page commerce-empty"><h1 class="page-title">Seguimiento del pedido</h1>' +
        '<p>Busca el pedido en el historial para ver su estado.</p><div class="tracking-links">' +
        '<a class="button" href="#/pedidos">Ver mis pedidos</a><a class="button btn-secondary" href="#/menu">Ver menú</a></div></section>';
    }

    const isPickup = order.fulfillment === "pickup";
    const steps = [...startingSteps, ...(isPickup ? pickupSteps : deliverySteps)];
    const progress = readProgress(order);
    const current = steps[progress];
    const schedule = order.schedule?.label;
    const id = escape(order.id);
    const amount = (value) => Number.isFinite(value) ? escape(formatMoney(value)) : "";
    const subtotal = amount(order.subtotal);
    const deliveryFee = amount(order.deliveryFee);
    const total = amount(order.total);
    const branch = typeof order.branch === "object" ? order.branch?.name : order.branch;
    return '<section class="wrap commerce-page tracking-page">' +
      '<nav class="breadcrumbs" aria-label="Ruta de navegación"><a href="#/">Inicio</a> <span aria-hidden="true">/</span>' +
      '<a href="#/pedidos">Mis pedidos</a> <span aria-hidden="true">/</span><span aria-current="page">Seguimiento</span></nav>' +
      '<header class="commerce-head"><h1 class="page-title">Seguimiento del pedido</h1><p>Pedido ' + id + '</p></header>' +
      '<div class="tracking-layout">' +
      '<article class="panel tracking-progress"><h2>Estado del pedido</h2>' +
      '<div class="tracking-current" aria-live="polite"><strong>' + current.title + '</strong><p>' + current.description + '</p></div>' +
      timeline(steps, progress) +
      '<p class="tracking-demo-notice">Seguimiento de prueba. Usa los botones para simular los cambios de estado.</p>' +
      '<div class="tracking-buttons">' +
      (progress < 3 ? '<button type="button" class="button" data-tracking-step="' + (progress + 1) + '" data-order-id="' + id + '">Simular siguiente estado</button>' : "") +
      '<button type="button" class="button btn-secondary" data-tracking-step="0" data-order-id="' + id + '"' +
      (progress === 0 ? " disabled" : "") + '>Reiniciar simulación</button></div></article>' +
      '<aside class="panel tracking-summary" aria-label="Detalles del pedido"><h2>Resumen</h2><dl>' +
      '<div><dt>Modalidad</dt><dd>' + (isPickup ? "Retiro en sede" : "Delivery") + '</dd></div>' +
      (branch ? '<div><dt>Sede</dt><dd>' + escape(branch) + '</dd></div>' : "") +
      (schedule ? '<div><dt>Programado para</dt><dd>' + escape(schedule) + '</dd></div>' : "") +
      (subtotal ? '<div><dt>Subtotal</dt><dd>' + subtotal + '</dd></div>' : "") +
      (deliveryFee && !isPickup ? '<div><dt>Envío</dt><dd>' + deliveryFee + '</dd></div>' : "") +
      '<div class="tracking-total"><dt>Total</dt><dd>' + (total || "Pendiente") + '</dd></div></dl></aside></div>' +
      '<div class="tracking-links"><a class="button btn-secondary" href="#/pedidos">Volver a mis pedidos</a>' +
      '<a class="button btn-secondary" href="#/menu">Ver menú</a></div></section>';
  }

  window.Tracking = { render };
}());
