(function () {
  "use strict";

  const officialSite = "https://theweb.chefmargaro.com/";
  const officialChannels = "https://linktr.ee/Chefmargaro";
  const contactEmail = "contacto@chefmargaro.com";
  const contactPhone = "584126274276";
  const openingHours = "Lunes a domingo · 12:00 a 22:00";

  const branches = [
    {
      id: "florida",
      city: "Caracas",
      name: "La Florida",
      address: "Av. Los Jardines, diagonal a Residencias Florida Suites",
      hours: openingHours,
      phone: "584129936933",
      map: "https://maps.app.goo.gl/7zP3rtdLTDMF8MASA"
    },
    {
      id: "catia",
      city: "Caracas",
      name: "Catia",
      address: "2.ª avenida con calle Ecuador, Catia",
      hours: openingHours,
      phone: "584244976720",
      map: "https://maps.app.goo.gl/QaMvkPUXFQvRDx26A?g_st=ic"
    },
    {
      id: "valencia",
      city: "Valencia",
      name: "Valencia",
      address: "C.C. Brisas del Valle, nivel terrazas, Remanso, San Diego",
      hours: openingHours,
      phone: "584148092543",
      map: "https://maps.app.goo.gl/5VH9D2DYEBUv4cT46"
    },
    {
      id: "maracay",
      city: "Maracay",
      name: "Maracay",
      address: "C.C. Las Américas, nivel feria, Av. Las Delicias",
      hours: openingHours,
      phone: "584144705159",
      map: "https://maps.app.goo.gl/7cc1Q58EbH7GVRak8"
    },
    {
      id: "barquisimeto",
      city: "Barquisimeto",
      name: "Barquisimeto",
      address: "C.C. Sambil, nivel terrazas",
      hours: openingHours,
      phone: "584145038161",
      map: "https://maps.app.goo.gl/dm42Nb6G3LnPAQVr7"
    }
  ];

  const questions = [
    {
      question: "¿Cómo hago un pedido?",
      answer: 'Elige la sede, abre el <a href="#/menu">menú</a> y agrega tus productos. Desde el carrito puedes revisar tu selección y continuar con los datos de entrega o retiro.'
    },
    {
      question: "¿Cómo consulto si hay delivery en mi zona?",
      answer: 'Agrega un producto al carrito, continúa al checkout y elige Delivery. Marca una ubicación en el mapa o selecciona una dirección de ejemplo para ver cómo se comprueba la cobertura. Las zonas y tarifas de la vista previa son ficticias. Para un pedido real, confirma los datos en la <a href="https://theweb.chefmargaro.com/" target="_blank" rel="noopener noreferrer">tienda oficial</a> o con tu <a href="#/sedes">sede</a>.'
    },
    {
      question: "¿Puedo retirar el pedido en la sede?",
      answer: 'En la vista previa puedes probar la opción Retiro en el paso de entrega. Consulta con la <a href="#/sedes">sede</a> las opciones y los horarios disponibles para pedidos reales.'
    },
    {
      question: "¿Puedo personalizar un producto?",
      answer: "Abre la ficha del producto y revisa las opciones disponibles. Si tienes una alergia o una restricción alimentaria, consulta los ingredientes y la preparación con la sede antes de pedir."
    },
    {
      question: "¿Dónde puedo ver mis pedidos?",
      answer: 'En <a href="#/pedidos">Mis pedidos</a> puedes consultar las compras simuladas. Para seguir o modificar un pedido real, contacta a la sede que lo recibió.'
    },
    {
      question: "¿Dónde veo los métodos de pago disponibles?",
      answer: 'En la vista previa puedes simular el pedido. Consulta y usa los métodos de pago vigentes en la <a href="https://theweb.chefmargaro.com/" target="_blank" rel="noopener noreferrer">tienda oficial</a>.'
    }
  ];

  function heading(title, description, eyebrow = "") {
    return `
      <nav class="breadcrumbs" aria-label="Ruta de navegación">
        <a href="#/">Inicio</a> <span aria-hidden="true">/</span>
        <span aria-current="page">${title}</span>
      </nav>
      <header class="page-title">
        ${eyebrow ? `<p class="eyebrow">${eyebrow}</p>` : ""}
        <h1>${title}</h1>
        <p class="muted">${description}</p>
      </header>
    `;
  }

  function externalLink(url, text, className = "") {
    return `<a class="${className}" href="${url}" target="_blank" rel="noopener noreferrer">${text}</a>`;
  }

  function whatsapp(phone) {
    return `https://api.whatsapp.com/send?phone=${phone}`;
  }

  function branchLabel(branch) {
    return branch.city === branch.name ? branch.name : `${branch.city} · ${branch.name}`;
  }

  function locations(activeBranchId) {
    const cards = branches.map((branch) => {
      const active = branch.id === activeBranchId;
      const label = branchLabel(branch);
      return `
        <article class="panel branch-card${active ? " branch-card--current" : ""}">
          ${active ? '<p class="branch-status">Sede seleccionada</p>' : ""}
          <h2>${label}</h2>
          <dl class="info-details branch-details">
            <div><dt>Dirección</dt><dd>${branch.address}</dd></div>
            <div><dt>Horario</dt><dd>${branch.hours}</dd></div>
          </dl>
          <div class="button-row">
            ${externalLink(branch.map, "Ver mapa", "button btn-secondary")}
            ${externalLink(whatsapp(branch.phone), "WhatsApp", "button btn-secondary")}
          </div>
          <button type="button" class="button" data-branch="${branch.id}" aria-label="Pedir en ${label}">
            ${active ? "Ver menú de esta sede" : "Elegir sede"}
          </button>
        </article>
      `;
    }).join("");

    return `
      <section class="wrap info-page">
        ${heading("Nuestras sedes", "Elige la sede para tu pedido o consulta su ubicación y atención por WhatsApp.")}
        <div class="info-grid branches-grid">${cards}</div>
      </section>
    `;
  }

  function about() {
    return `
      <section class="wrap info-page">
        ${heading("Nosotros", "Somos Chef Margaro. ¡Un placer cocinarles!")}
        <div class="brand-story pattern-surface">
          <img src="assets/brand-store.webp" alt="Sushi servido al estilo Chef Margaro" width="820" height="580" loading="lazy">
          <article class="panel brand-story-copy">
            <h2>De nuestra cocina a tu mesa</h2>
            <p>Chef Margaro nació como un emprendimiento en casa en San Diego, Carabobo. Queríamos hacer un sushi de porciones generosas, con más proteína y a un precio que invitara a compartirlo.</p>
            <p>Estamos en Caracas, Valencia, Maracay y Barquisimeto.</p>
            <div class="button-row">
              <a class="button" href="#/menu">Explorar menú</a>
              <a class="button btn-secondary" href="#/sedes">Ver sedes</a>
            </div>
          </article>
        </div>
        <div class="info-grid brand-purpose">
          <article class="panel">
            <h2>Nuestra misión</h2>
            <p>Servir sushi de calidad, con porciones generosas y precios accesibles, y atender cada pedido con el mismo cuidado del primer día.</p>
          </article>
          <article class="panel">
            <h2>Nuestra visión</h2>
            <p>Crecer como red de franquicias y llevar a más ciudades una experiencia cercana, pensada para disfrutar en familia.</p>
          </article>
        </div>
      </section>
    `;
  }

  function contact() {
    return `
      <section class="wrap info-page">
        ${heading("Contáctanos", "Encuentra el canal de atención para tu consulta.")}
        <div class="contact-layout">
          <form class="panel contact-form" id="contact-form" aria-labelledby="contact-form-title" aria-describedby="contact-preview" autocomplete="off">
            <h2 id="contact-form-title">Escríbenos</h2>
            <p id="contact-preview" class="contact-preview">Formulario de prueba. El envío se simula y los datos se descartan.</p>
            <div class="contact-fields">
              <label class="commerce-field" for="contact-name"><span>Nombre</span><input id="contact-name" name="name" required maxlength="100"></label>
              <label class="commerce-field" for="contact-email"><span>Correo electrónico</span><input id="contact-email" name="email" type="email" required maxlength="254"></label>
            </div>
            <label class="commerce-field" for="contact-message"><span>Mensaje</span><textarea id="contact-message" name="message" rows="5" required maxlength="2000"></textarea></label>
            <button class="button" type="submit">Probar envío</button>
            <p class="contact-feedback" id="contact-feedback" role="status"></p>
          </form>
          <aside class="contact-channels" aria-label="Canales de atención">
            <article class="panel">
              <h2>Atención de la tienda</h2>
              <dl class="info-details">
                <div><dt>Teléfono</dt><dd><a href="tel:+${contactPhone}">+58 412-6274276</a></dd></div>
                <div><dt>Correo</dt><dd><a href="mailto:${contactEmail}">${contactEmail}</a></dd></div>
                <div><dt>Horario</dt><dd>${openingHours}</dd></div>
              </dl>
              ${externalLink(whatsapp(contactPhone), "Abrir WhatsApp", "button btn-secondary")}
            </article>
            <article class="panel">
              <h2>Contacta a tu sede</h2>
              <p>Para consultar cobertura o un pedido activo, habla con la sede que te atiende.</p>
              <a class="button btn-secondary" href="#/sedes">Buscar mi sede</a>
              ${externalLink(officialChannels, "Ver redes oficiales", "button btn-secondary")}
            </article>
          </aside>
        </div>
      </section>
    `;
  }

  function faq() {
    return `
      <section class="wrap info-page">
        ${heading("Ayuda", "Preguntas frecuentes sobre pedidos, productos y entregas.")}
        <div class="faq-list">
          ${questions.map(({question, answer}) => `
            <details class="panel faq-item">
              <summary>${question}</summary>
              <p>${answer}</p>
            </details>
          `).join("")}
        </div>
        <p class="info-next"><a class="button" href="#/contacto">Contactar a Chef Margaro</a></p>
      </section>
    `;
  }

  function policies() {
    return `
      <section class="wrap info-page">
        ${heading("Políticas de compra y privacidad", "Consulta las condiciones aplicables a un pedido real con Chef Margaro.")}
        <div class="info-grid">
          <article class="panel">
            <h2>Entregas y retiro</h2>
            <p>Confirma con tu sede la cobertura, los horarios, las tarifas de delivery y las opciones de retiro.</p>
            <a class="button btn-secondary" href="#/sedes">Consultar mi sede</a>
          </article>
          <article class="panel">
            <h2>Cambios y cancelaciones</h2>
            <p>Si necesitas cambiar o cancelar un pedido real, comunícate con la sede que lo recibió y ten a mano el número de pedido.</p>
            <a class="button btn-secondary" href="#/contacto">Ver canales de atención</a>
          </article>
          <article class="panel">
            <h2>Privacidad y pago</h2>
            <p>Usa datos de ejemplo en esta vista previa. Para consultar las condiciones vigentes de privacidad y pago, visita la tienda oficial o escribe a atención.</p>
            ${externalLink(officialSite, "Ir a la tienda oficial", "button btn-secondary")}
          </article>
        </div>
      </section>
    `;
  }

  document.addEventListener("submit", (event) => {
    if (event.target.id !== "contact-form") return;
    event.preventDefault();
    event.target.reset();
    event.target.querySelector("#contact-feedback").textContent = "Prueba completada. El mensaje se descartó.";
  });

  window.Sections = { branches, locations, about, contact, faq, policies };
}());
