"use strict";

const PRODUCTS = catalogProducts;
const catalogBranch = "florida";
const $ = (selector, root = document) => root.querySelector(selector);
const icons = {
  bag: '<path d="M4 8h16l1 13H3L4 8Z"/><path d="M8 10V6a4 4 0 0 1 8 0v4"/>',
  pin: '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
  arrow: '<path d="M4 12h15m-6-6 6 6-6 6"/>',
  chevron: '<path d="m8 10 4 4 4-4"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  minus: '<path d="M5 12h14"/>',
  check: '<path d="m5 12 4 4L19 6"/>',
  truck: '<path d="M2 5h13v11H2zm13 4h4l3 4v3h-7"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
  store: '<path d="M4 10v10h16V10M3 10l2-6h14l2 6M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0M10 20v-5h4v5"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/>',
  external: '<path d="M13 5h6v6m0-6-9 9m7-1v6H5V7h6"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  close: '<path d="m6 6 12 12M6 18 18 6"/>',
  user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/>',
  phone: '<path d="m6 3 4 4-2 3a14 14 0 0 0 6 6l3-2 4 4c-1 2-2 3-4 3C10 20 4 14 3 7c0-2 1-3 3-4Z"/>',
  search: '<circle cx="10.5" cy="10.5" r="6"/><path d="m15 15 5 5"/>',
  info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
  back: '<path d="M20 12H5m6-6-6 6 6 6"/>',
};

function icon(name, size = 20) {
  return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (icons[name] || "") + "</svg>";
}

function escapeHTML(value) {
  return String(value ?? "").replace(/[&<>"']/g, char => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[char]);
}

function formatMoney(value) {
  return "Ref " + Number(value).toFixed(2);
}

function numberPrice(product) {
  return Number(product.price.match(/[\d.]+/)?.[0]);
}

function localRead(key, fallback) {
  try { return JSON.parse(localStorage.getItem("cm-tienda-v2-" + key)) ?? fallback; }
  catch { return fallback; }
}

function localWrite(key, value) {
  try { localStorage.setItem("cm-tienda-v2-" + key, JSON.stringify(value)); }
  catch { /* El flujo sigue en memoria cuando el navegador restringe el almacenamiento local. */ }
}

const categories = [
  { key: "sin-topping", name: "Combos sin topping", cover: "combo/12",
    ids: ["combo/12", "combo/13", "combo/14", "combo/15", "combo/16"] },
  { key: "con-toppings", name: "Combos con toppings", cover: "combo/17",
    ids: ["combo/17", "combo/18", "combo/19", "combo/32"] },
  { key: "pollo", name: "Pollo crispy", cover: "combo/20", sourceCategory: "Pollo crispy" },
  { key: "extras", name: "Extras", cover: "extra/15", sourceCategory: "Extra" },
];
const rollsById = new Map([
  ["combo/12",50], ["combo/13",40], ["combo/14",40], ["combo/15",20], ["combo/16",10],
  ["combo/17",50], ["combo/18",20], ["combo/19",10], ["combo/32",50],
]);
const homePlans = [
  { id: "pareja", label: "En pareja", products: ["combo/18", "combo/15"] },
  { id: "compartir", label: "Para compartir", products: ["combo/14", "combo/17"] },
  { id: "crispy", label: "Antojo crispy", products: ["combo/22", "combo/21"] },
];
const instagramProfile = "https://www.instagram.com/chefmargaro/";
const instagramReels = [
  { id: "DcM1SaOAGSF", title: "El tamaño de nuestros rolls" },
  { id: "DUb15isDcBr", title: "Crunch o Ensalada Dinamita" },
  { id: "DeSTAt8MK2G", title: "Así preparamos el ceviche" },
];
const rollFilters = [10,20,40,50];
const includedExtras = {
  "combo/12":["extra/43"], "combo/13":["extra/7","extra/43"],
  "combo/17":["extra/8","extra/43"], "combo/18":["extra/8"], "combo/19":["extra/8"],
  "combo/20":["extra/39","extra/43"], "combo/21":["extra/39"], "combo/22":["extra/39"],
  "combo/32":["extra/7","extra/8","extra/43"],
};
const branches = Sections.branches;
const listedInAudit = new Set(PRODUCTS.map(product => product.path));
const blockedConfigurations = new Set([
  "combo/15","combo/16","combo/18","combo/19","extra/40","extra/41","extra/42","extra/43","extra/44",
]);
let branchId = localRead("branch", catalogBranch);
if (!branches.some(branch => branch.id === branchId)) branchId = catalogBranch;
let cartLines = localRead("cart", []);
let cartBranchReview = localRead("cart-branch-review", false);
let orders = localRead("orders", []);
let currentOrder = orders[0];
let searchText = "";
let sortOrder = "featured";
let rollFilter = "";
let availabilityFilter = "";
let focusSearchOnMenu = false;
let toastTimer;

const productId = product => product.path.slice(1);
const branch = () => branches.find(location => location.id === branchId);
const branchLabel = location => location.name === location.city ? location.name : location.city + " · " + location.name;
const route = () => location.hash.replace(/^#\/?/, "").split("?")[0];
const findProduct = id => PRODUCTS.find(product => productId(product) === id);
const normalize = value => String(value).normalize("NFD").replace(/\p{Diacritic}/gu, "").toLowerCase();

function isListed(product) {
  // The public catalog was identical across the five branches during the review.
  return branches.some(location => location.id === branchId) && listedInAudit.has(product?.path);
}

function categoryProducts(category) {
  return category.ids
    ? category.ids.map(findProduct).filter(Boolean)
    : PRODUCTS.filter(product => product.category === category.sourceCategory);
}

function menuHref(key = "") {
  return "#/menu" + (key ? "/" + key : "");
}

function getCart() {
  return cartLines.map((line, index) => {
    const product = findProduct(line.id);
    const review = !isListed(product) ? "No figura en el menú de esta sede." :
      !Configurator.valid(line.id, line.option || "") ? "Revisa la configuración antes de seguir." : "";
    return { ...product, ...line, index, name:product?.name || "Producto anterior",
      price: product ? numberPrice(product) : 0, priceLabel: product?.price, review };
  });
}

function subtotal(items) {
  return items.reduce((sum, item) => sum + Math.round(item.price * 100) * item.qty, 0) / 100;
}

function suggestedExtras(items) {
  const excluded = new Set(items.flatMap(item => [item.id, ...(includedExtras[item.id] ?? [])]));
  return ["extra/8","extra/39","extra/21","extra/43","extra/7","extra/44"]
    .filter(id => !excluded.has(id) && !blockedConfigurations.has(id)).map(findProduct).filter(isListed).slice(0,3);
}

function showMobileCart() {
  const container = $("#mobile-cart");
  const items = getCart();
  const count = items.reduce((total, item) => total + item.qty, 0);
  container.hidden = !count || /^(carrito|pedido|confirmacion)$/.test(route());
  document.body.classList.toggle("mobile-cart-visible", !container.hidden);
  container.innerHTML = container.hidden ? "" :
    '<a href="#/carrito" class="mobile-cart-link">' + icon("bag",21) +
    '<span><strong>Ver mi pedido</strong><small>' + count + (count === 1 ? " producto" : " productos") +
    '</small></span><strong>' + formatMoney(subtotal(items)) + '</strong>' + icon("arrow",18) + '</a>';
}

function toast(message) {
  const element = $("#toast");
  element.innerHTML = icon("check", 18) + "<span>" + escapeHTML(message) + "</span>";
  element.classList.add("visible");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => element.classList.remove("visible"), 3000);
}

function navLink(href, label, active) {
  return '<a href="#/' + href + '"' + (active ? ' aria-current="page"' : "") + ">" + label + "</a>";
}

function showHeader(view) {
  const count = getCart().reduce((sum, item) => sum + item.qty, 0);
  $("#site-header").innerHTML =
    '<div class="wrap header-inner">' +
    '<a class="brand" href="#/" aria-label="Chef Margaro, inicio"><img src="assets/brand-mark.png" alt="" width="60" height="60"></a>' +
    '<nav aria-label="Navegación principal" class="desktop-nav">' +
      navLink("", "Inicio", view === "") +
      navLink("menu", "Menú", /^(menu|producto)(\/|$)/.test(view)) +
      navLink("recomendacion", "Roll mixto", view === "recomendacion") +
      navLink("sedes", "Sedes", view === "sedes") +
      navLink("nosotros", "Nosotros", view === "nosotros") +
    '</nav><div class="header-tools"><a class="header-search" href="#/menu" data-focus-search aria-label="Buscar en el menú">' + icon("search",19) + '</a><button type="button" class="location-button" data-open-location aria-label="Cambiar sede, ' +
      escapeHTML(branchLabel(branch())) + '">' + icon("pin") +
      '<span><small>Tu sede</small><strong>' + escapeHTML(branch().name) + '</strong></span>' + icon("chevron", 15) +
    '</button><a class="cart-button" href="#/carrito" aria-label="Carrito, ' + count + ' productos">' +
      icon("bag", 20) + '<span class="cart-label">Mi pedido</span><span class="cart-count">' + count + '</span></a></div></div>' +
    '<nav aria-label="Navegación móvil" class="mobile-nav wrap">' +
      navLink("", "Inicio", view === "") +
      navLink("menu", "Menú", /^(menu|producto)(\/|$)/.test(view)) +
      navLink("recomendacion", "Roll mixto", view === "recomendacion") +
      navLink("sedes", "Sedes", view === "sedes") +
      navLink("pedidos", "Mis pedidos", view === "pedidos") + '</nav>';
}

function showFooter() {
  $("#site-footer").innerHTML = [
    '<div class="wrap footer-grid"><div class="footer-brand">',
    '<a class="brand" href="#/" aria-label="Chef Margaro, inicio"><img src="assets/brand-mark.png" alt="" width="60" height="60"></a>',
    '<p>Sushi y pollo crispy para pedir a domicilio o retirar en tienda.</p></div>',
    '<div><h2>Menú</h2>' + categories.map(category =>
      '<a href="' + menuHref(category.key) + '">' + category.name + '</a>').join("") + '</div>',
    '<div><h2>Chef Margaro</h2><a href="#/sedes">Nuestras sedes</a><a href="#/nosotros">Nosotros</a><a href="#/contacto">Contacto</a></div>',
    '<div><h2>Tu compra</h2><a href="#/pedidos">Mis pedidos</a><a href="#/ayuda">Preguntas frecuentes</a><a href="#/politicas">Políticas y condiciones</a></div></div>',
    '<div class="wrap footer-bottom"><span>Chef Margaro</span><span>Propuesta de tienda · Pedidos de prueba</span></div>',
  ].join("");
}

function card(product) {
  const id = productId(product);
  const href = "#/producto/" + id;
  const requiresOptions = blockedConfigurations.has(id);
  return '<article class="product-card"><a class="product-picture" href="' + href + '" tabindex="-1" aria-hidden="true">' +
    ProductPhoto.render(product, {decorative:true}) + '</a>' +
    '<div class="product-card-copy">' +
    '<h3><a href="' + href + '">' + escapeHTML(product.name) + '</a></h3>' +
    (requiresOptions ? '<span class="product-option-status">Requiere opciones</span>' : '') + '<div class="product-card-bottom">' +
    '<span class="product-price">' + escapeHTML(product.price) + '</span><a class="card-cta" href="' + href +
    '" aria-label="' + escapeHTML((requiresOptions ? "Ver " : "Elegir ") + product.name) + '">' + icon(requiresOptions ? "arrow" : "plus", 21) + '</a></div></div></article>';
}

function homePlanCards(plan) {
  return plan.products.map(id => card(findProduct(id))).join("");
}

function homePlanSection() {
  return '<section class="home-plans" aria-labelledby="home-plans-title">' +
    '<div class="plan-intro pattern-surface"><p class="plan-slogan">¡Aquí el <strong>TAMAÑO</strong> SI IMPORTA!</p>' +
    '<h2 id="home-plans-title">¿Cuál es el plan de hoy?</h2>' +
    '<div class="plan-buttons" role="group" aria-label="Elige tu plan">' +
    homePlans.map((plan, index) => '<button type="button" data-home-plan="' + plan.id +
      '" aria-controls="home-plan-results" aria-pressed="' + String(index === 0) + '">' +
      plan.label + icon("arrow", 17) + '</button>').join("") + '</div></div>' +
    '<div class="plan-picks"><p class="chef-sr-only" id="home-plan-status" role="status"></p>' +
    '<div class="product-grid" id="home-plan-results" aria-label="Combos del plan seleccionado">' +
    homePlanCards(homePlans[0]) + '</div></div></section>';
}

function chefSpotlight() {
  return '<aside class="chef-spotlight"><a class="chef-spotlight-link pattern-surface" href="#/recomendacion">' +
    '<div><p class="eyebrow">Recomendación del chef</p><h2>¿Quieres ver qué lleva?</h2>' +
    '<span class="chef-spotlight-action">Explora el Roll Mixto ' + icon("arrow", 19) + '</span></div>' +
    '<img src="assets/margarito.png" width="960" height="1120" alt="" loading="lazy" decoding="async"></a></aside>';
}

function instagramSection() {
  return '<section class="home-instagram pattern-surface" id="home-instagram" aria-labelledby="instagram-title">' +
    '<header class="instagram-copy"><div><p class="eyebrow">@chefmargaro</p><h2 id="instagram-title">Chef Margaro en video</h2></div>' +
    '<a class="text-link" href="' + instagramProfile +
    '" target="_blank" rel="noopener noreferrer">Ver perfil ' + icon("external", 17) + '</a></header>' +
    '<div class="instagram-reels">' + instagramReels.map(reel =>
      '<article class="reel-embed"><h3>' + escapeHTML(reel.title) + '</h3><div class="reel-frame">' +
      '<iframe class="reel-player" src="https://www.instagram.com/reel/' + reel.id + '/embed/" title="' +
      escapeHTML(reel.title + ' · Reel de Chef Margaro') + '" loading="lazy" ' +
      'allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen ' +
      'referrerpolicy="strict-origin-when-cross-origin"></iframe></div></article>').join("") + '</div></section>';
}

function home() {
  const heroProduct = findProduct("combo/32");
  return '<section class="poster" aria-labelledby="hero-title"><div class="poster-paper" aria-hidden="true"></div>' +
    '<div class="wrap poster-inner"><div class="poster-copy"><span class="poster-kicker">CHEF MARGARO</span>' +
    '<h1 id="hero-title"><span>Sushi &amp;</span><em>delivery</em></h1><p>Elige tu combo y pídelo a domicilio o para retirar en tienda.</p>' +
    '<div class="poster-actions"><a class="button poster-primary" href="#/menu">Ver menú ' + icon("arrow", 18) + '</a>' +
    '<a class="poster-secondary" href="#/recomendacion">Descubre el roll mixto ' + icon("arrow", 17) + '</a></div></div>' +
    '<a class="poster-food" href="#/producto/combo/32" aria-label="Ver Combo Recargado"><img src="' + heroProduct.photo +
    '" alt="Combo Recargado de Chef Margaro" width="1080" height="1080" fetchpriority="high">' +
    '<span class="poster-product"><span><strong>' + escapeHTML(heroProduct.name) + '</strong><small>' +
    escapeHTML(heroProduct.price) + '</small></span>' + icon("arrow", 18) + '</span></a></div></section>' +
    '<div class="wrap home-sections">' + homePlanSection() +
    '<section class="home-categories" aria-labelledby="craving"><div class="section-heading"><h2 id="craving">Explora el menú</h2>' +
    '<a class="text-link" href="#/menu">Ver todos ' + icon("arrow", 17) + '</a></div>' +
    '<div class="category-grid">' + categories.map(category =>
      '<a class="category-card category-' + category.key + '" href="' + menuHref(category.key) + '"><div><h3>' +
      category.name + '</h3><span class="category-arrow">' + icon("arrow", 19) + '</span></div>' +
      '<span class="category-visual">' + ProductPhoto.render(findProduct(category.cover), {decorative:true}) + '</span></a>').join("") + '</div></section>' +
    chefSpotlight() +
    '<section class="home-editorial" aria-labelledby="new-menu-title"><div class="section-heading"><h2 id="new-menu-title">Novedades del menú</h2></div>' +
    '<div class="product-grid">' + ["combo/32","extra/45"].map(id => card(findProduct(id))).join("") + '</div></section>' +
    '<section class="location-band pattern-surface"><div><h2>Encuentra tu sede</h2><p>Consulta la ubicación y los canales de contacto de cada tienda.</p></div>' +
    '<a class="button" href="#/sedes">' + icon("pin") + ' Ver sedes ' + icon("arrow", 18) + '</a></section>' +
    instagramSection() + '</div>';
}

function menu(key) {
  const allCategories = [{key: "", name: "Todo el menú"}, ...categories];
  return '<section class="wrap content-page catalog-page"><div class="breadcrumbs"><a href="#/">Inicio</a><span>›</span> Menú</div>' +
    '<div class="page-title catalog-title pattern-surface"><h1>Menú</h1>' +
    '<button class="button btn-secondary" type="button" data-open-location>' + icon("pin") + ' ' + escapeHTML(branchLabel(branch())) + '</button></div>' +
    catalogNotice() +
    '<div class="menu-filters"><nav class="category-tabs" aria-label="Categorías del menú">' +
    allCategories.map(cat => '<a href="' + menuHref(cat.key) + '"' +
      (cat.key === key ? ' aria-current="page"' : "") + '>' + cat.name + '</a>').join("") + '</nav>' +
    '<label class="search-field">' + icon("search", 18) + '<input type="search" id="search" aria-label="Buscar en el menú" placeholder="Buscar producto" value="' +
      escapeHTML(searchText) + '"></label></div>' +
    ((!key || key === "sushi" || key === "sin-topping" || key === "con-toppings") ?
      '<div class="roll-filters" role="group" aria-label="Cantidad de rolls"><span>Cantidad de rolls</span>' +
      ["",...rollFilters].map(value => '<button type="button" data-roll-count="' + value + '" aria-pressed="' +
      String(rollFilter === String(value)) + '">' + (value ? value + " rolls" : "Cualquiera") + '</button>').join("") + '</div>' : '') +
    '<div class="results-bar"><span id="result-count" aria-live="polite"></span><div class="menu-list-controls">' +
    '<label><select id="availability" aria-label="Disponibilidad del menú"><option value="">Disponibilidad</option>' +
    '<option value="ready">Se puede añadir en esta prueba</option><option value="review">Requiere opciones</option></select></label>' +
    '<label><select id="sort" aria-label="Orden del menú">' +
      '<option value="featured">Recomendados</option><option value="price-asc">Menor precio</option><option value="price-desc">Mayor precio</option><option value="name">Nombre, A–Z</option><option value="name-desc">Nombre, Z–A</option></select></label></div></div>' +
    '<div class="menu-sections" id="product-grid"></div></section>';
}

function catalogNotice() {
  return '<p class="catalog-status-hint">Catálogo de referencia · ' + escapeHTML(branchLabel(branch())) +
    '. La disponibilidad se actualiza en la tienda oficial.</p>';
}

function showMenuItems(key) {
  const grid = $("#product-grid");
  if (!grid) return;
  const query = normalize(searchText.trim());
  const activeGroups = categories.filter(category =>
    !key || category.key === key || (key === "sushi" && category.ids));
  const groups = activeGroups.map(category => {
    const products = categoryProducts(category).filter(product =>
      (!rollFilter || rollsById.get(productId(product)) === Number(rollFilter)) &&
      (!availabilityFilter || (blockedConfigurations.has(productId(product)) === (availabilityFilter === "review"))) &&
      normalize(product.name + " " + product.category + " " + category.name).includes(query));
    if (sortOrder === "price-asc") products.sort((a, b) => numberPrice(a) - numberPrice(b));
    if (sortOrder === "price-desc") products.sort((a, b) => numberPrice(b) - numberPrice(a));
    if (sortOrder === "name") products.sort((a, b) => a.name.localeCompare(b.name, "es"));
    if (sortOrder === "name-desc") products.sort((a, b) => b.name.localeCompare(a.name, "es"));
    return { category, products };
  }).filter(group => group.products.length);
  const count = groups.reduce((sum, group) => sum + group.products.length, 0);
  $("#result-count").textContent = count + (count === 1 ? " producto" : " productos");
  grid.innerHTML = count ? groups.map(({category, products}) =>
    '<section class="menu-section" data-menu-section="' + category.key + '" aria-labelledby="menu-heading-' + category.key + '">' +
    '<header class="menu-section-title"><h2 id="menu-heading-' + category.key + '">' + category.name + '</h2>' +
    '<span>' + products.length + (products.length === 1 ? " producto" : " productos") + '</span></header>' +
    '<div class="product-grid">' + products.map(card).join("") + '</div></section>').join("") :
    '<div class="panel empty-state"><h2>No encontramos productos</h2><p>Prueba con otro nombre o cambia de categoría.</p><button class="button btn-secondary" type="button" data-reset-search>Borrar búsqueda</button></div>';
}

function notFound() {
  return '<div class="wrap content-page"><div class="panel empty-state"><h1>Página no encontrada</h1><p>Vuelve al menú para continuar.</p><a class="button" href="#/menu">Ver menú ' +
    icon("arrow") + '</a></div></div>';
}

const pageLabels = {menu:"Menú", recomendacion:"Roll mixto", producto:"Producto", carrito:"Carrito", pedido:"Finalizar pedido", confirmacion:"Confirmación",
  pedidos:"Mis pedidos", editar:"Editar producto", seguimiento:"Seguimiento del pedido",
  sedes:"Sedes", nosotros:"Nosotros", contacto:"Contacto", ayuda:"Ayuda", politicas:"Políticas y condiciones"};

function render() {
  const view = route();
  const [page, key = ""] = view.split("/");
  const id = view.slice("producto/".length);
  const items = getCart();
  const editItem = /^\d+$/.test(key) ? items[Number(key)] : undefined;
  const ctx = { items, formatMoney, branch: branch(), orders, order: currentOrder, cartBranchReview,
    hasBlockedItems: items.some(item => item.review),
    subtotal: subtotal(items), suggestions: suggestedExtras(items),
    totalRolls: items.reduce((sum, item) => sum + (rollsById.get(item.id) ?? 0) * item.qty, 0) };
  const pages = {
    "": home,
    menu: () => menu(key),
    recomendacion: () => ChefRoll.render({ standalone: true }),
    producto: () => findProduct(id) ? Commerce.detail(id, ctx) : notFound(),
    editar: () => findProduct(editItem?.id) ? Commerce.detail(editItem.id, { ...ctx, editItem }) : notFound(),
    carrito: () => Commerce.cart(ctx),
    pedido: () => ctx.hasBlockedItems ? Commerce.cart(ctx) : CheckoutV5.render(ctx),
    seguimiento: () => Tracking.render(orders.find(order => order.id === key), formatMoney),
    confirmacion: () => Commerce.confirmation(ctx),
    pedidos: () => Commerce.orders(ctx),
    sedes: () => Sections.locations(branchId),
    nosotros: Sections.about,
    contacto: Sections.contact,
    ayuda: Sections.faq,
    politicas: Sections.policies,
  };
  showHeader(view);
  document.title = ((page === "producto" && findProduct(id)?.name) || pageLabels[page] || "Tienda") + " · Chef Margaro";
  const main = $("#main");
  main.innerHTML = Object.hasOwn(pages, page) ? pages[page]() : notFound();
  ChefRoll.init(main);
  Configurator.mount(main);
  CheckoutV5.mount(main, {onComplete: finishOrder});
  showMobileCart();
  if (page === "menu") {
    $("#sort").value = sortOrder;
    $("#availability").value = availabilityFilter;
    showMenuItems(key);
  }
}

function showLocations() {
  const dialog = $("#location-dialog");
  dialog.innerHTML = '<div class="location-dialog-body"><div class="dialog-top"><div><h2 id="location-title">Elige tu sede</h2>' +
    '<p>Consulta el punto de entrega o retiro que prefieras.</p></div><form method="dialog"><button class="icon-button" aria-label="Cerrar">' +
    icon("close", 22) + '</button></form></div><div class="location-list">' +
    branches.map(location => '<button type="button" data-branch="' + escapeHTML(location.id) + '" class="location-option' +
      (location.id === branchId ? " selected" : "") + '">' + icon("pin") + '<span><strong>' + escapeHTML(location.name) +
      '</strong><small>' + escapeHTML(location.city) + '</small></span>' + icon(location.id === branchId ? "check" : "arrow") + '</button>').join("") +
    '</div><p class="dialog-note">Catálogo de referencia · Caracas, La Florida</p></div>';
  if (!dialog.open) dialog.showModal();
}

function updateCart() {
  localWrite("cart", cartLines);
  render();
}

function upsertCartLine(id, qty, notes = "", option = "") {
  if (!isListed(findProduct(id)) || !Configurator.valid(id, option)) return false;
  const key = [id, notes, option].map(encodeURIComponent).join("|");
  const existing = cartLines.find(item => item.key === key);
  if (existing) existing.qty = Math.min(99, existing.qty + qty);
  else cartLines.push({ id, key, qty, notes, option });
  return true;
}

function saveCartLine(index, id, qty, notes, option) {
  if (cartLines[index]?.id !== id || !isListed(findProduct(id)) || !Configurator.valid(id, option)) return;
  const key = [id, notes, option].map(encodeURIComponent).join("|");
  const matching = cartLines.find((line, position) => position !== index && line.key === key);
  if (matching && matching.qty + qty > 99) {
    toast("Esta combinación ya tiene " + matching.qty + " unidades. El máximo por artículo es 99.");
    return;
  }
  if (matching) {
    matching.qty += qty;
    cartLines.splice(index, 1);
  } else {
    cartLines[index] = {id, key, qty, notes, option};
  }
  localWrite("cart", cartLines);
  location.hash = "#/carrito";
  toast("Cambios guardados en tu pedido");
}

function addProduct(id, qty, notes, option) {
  if (!upsertCartLine(id, qty, notes, option)) return;
  localWrite("cart", cartLines);
  showHeader(route());
  showMobileCart();
  const feedback = $("#product-added");
  if (feedback) feedback.hidden = false;
  toast("Producto agregado a tu pedido");
}

function repeatOrder(id) {
  const previous = orders.find(order => order.id === id);
  if (!previous) return;
  let added = 0;
  for (const item of previous.items) {
    const qty = Math.max(1, Math.min(99, Number(item.qty) || 1));
    if (upsertCartLine(item.id, qty, "", item.option || "")) added++;
  }
  if (!added) {
    toast("No hay productos de ese pedido que se puedan recuperar.");
    return;
  }
  localWrite("cart", cartLines);
  location.hash = "#/carrito";
  toast(added === previous.items.length ? "Pedido cargado. Revisa los precios y opciones." : "Pedido cargado parcialmente. Revisa los artículos disponibles.");
}

function updateQuantity(action, key) {
  const index = cartLines.findIndex(item => item.key === key);
  if (index < 0) return;
  if (action === "remove") cartLines.splice(index, 1);
  else cartLines[index].qty = Math.max(1, Math.min(99, cartLines[index].qty + (action === "increase" ? 1 : -1)));
  updateCart();
  Array.from($("#main").querySelectorAll("[data-commerce-action]"))
    .find(button => button.dataset.id === key && button.dataset.commerceAction === action && !button.disabled)?.focus();
}

document.addEventListener("click", event => {
  const planButton = event.target.closest("[data-home-plan]");
  if (planButton) {
    if (planButton.getAttribute("aria-pressed") === "true") return;
    const plan = homePlans.find(item => item.id === planButton.dataset.homePlan);
    if (!plan) return;
    document.querySelectorAll("[data-home-plan]").forEach(button =>
      button.setAttribute("aria-pressed", String(button === planButton)));
    $("#home-plan-results").innerHTML = homePlanCards(plan);
    $("#home-plan-status").textContent = "Mostrando dos combos de «" + plan.label + "».";
    return;
  }
  const skip = event.target.closest("[data-skip]");
  if (skip) {
    event.preventDefault();
    $("#main").focus();
    return;
  }
  if (event.target.closest("[data-focus-search]")) {
    event.preventDefault();
    if (route() === "menu") $("#search").focus();
    else {
      focusSearchOnMenu = true;
      location.hash = "#/menu";
    }
    return;
  }
  const branchButton = event.target.closest("[data-branch]");
  if (branchButton && branches.some(location => location.id === branchButton.dataset.branch)) {
    if (branchId !== branchButton.dataset.branch && cartLines.length) {
      cartBranchReview = true;
      localWrite("cart-branch-review", true);
    }
    branchId = branchButton.dataset.branch;
    localWrite("branch", branchId);
    $("#location-dialog").close();
    if (route() === "sedes") {
      location.hash = "#/menu";
      toast("Sede seleccionada: " + branchLabel(branch()));
      return;
    }
    render();
    $("[data-open-location]")?.focus();
    toast("Sede seleccionada: " + branchLabel(branch()));
    return;
  }
  if (event.target.closest("[data-open-location]")) showLocations();
  if (event.target === $("#location-dialog")) $("#location-dialog").close();
  if (event.target.closest("[data-reset-search]")) {
    searchText = "";
    rollFilter = "";
    availabilityFilter = "";
    $("#search").value = "";
    $("#availability").value = "";
    $("#main").querySelectorAll("[data-roll-count]").forEach(button =>
      button.setAttribute("aria-pressed", String(button.dataset.rollCount === "")));
    showMenuItems(route().split("/")[1] || "");
    $("#search").focus();
  }
  const rolls = event.target.closest("[data-roll-count]");
  if (rolls) {
    rollFilter = rolls.dataset.rollCount;
    $("#main").querySelectorAll("[data-roll-count]").forEach(button =>
      button.setAttribute("aria-pressed", String(button === rolls)));
    showMenuItems(route().split("/")[1] || "");
    return;
  }
  const statusButton = event.target.closest("[data-tracking-step]");
  if (statusButton) {
    const order = orders.find(record => record.id === statusButton.dataset.orderId);
    const step = Number(statusButton.dataset.trackingStep);
    if (!order || !Number.isInteger(step) || step < 0 || step > 3) return;
    order.progress = step;
    localWrite("orders", orders);
    render();
    $("#main").querySelector(".tracking-current")?.setAttribute("tabindex", "-1");
    $("#main").querySelector(".tracking-current")?.focus({preventScroll:true});
    return;
  }

  const button = event.target.closest("[data-commerce-action]");
  if (!button) return;
  const {commerceAction: action, id, delta} = button.dataset;
  if (action === "clear") {
    cartLines = [];
    updateCart();
  } else if (action === "quantity") {
    Commerce.changeQuantity(button.closest("form"), Number(delta));
  } else if (action === "suggestion" && upsertCartLine(id, 1)) {
    updateCart();
    $("#cart-suggestions-title")?.focus({preventScroll:true});
    toast("Extra agregado a tu pedido");
  } else if (action === "repeat") {
    repeatOrder(id);
  } else if (["increase", "decrease", "remove"].includes(action)) {
    updateQuantity(action, id);
  }
});

document.addEventListener("input", event => {
  if (event.target.id === "search") {
    searchText = event.target.value;
    showMenuItems(route().split("/")[1] || "");
  }
});

document.addEventListener("change", event => {
  if (event.target.id === "sort") {
    sortOrder = event.target.value;
    showMenuItems(route().split("/")[1] || "");
  }
  if (event.target.id === "availability") {
    availabilityFilter = event.target.value;
    showMenuItems(route().split("/")[1] || "");
  }
});

document.addEventListener("submit", event => {
  if (event.defaultPrevented) return;
  const form = event.target;
  const formId = form.getAttribute("id");
  if (formId !== "product-config") return;
  event.preventDefault();
  const fields = new FormData(form);
  const id = String(fields.get("id") || route().slice("producto/".length));
  const qty = Math.max(1, Math.min(99, parseInt(fields.get("qty"), 10) || 1));
  const notes = String(fields.get("notes") || "").trim();
  const option = String(fields.get("option") || "").trim();
  if (fields.has("edit-index")) saveCartLine(Number(fields.get("edit-index")), id, qty, notes, option);
  else addProduct(id, qty, notes, option);
});

function finishOrder({fulfillment, deliveryFee, schedule}) {
  const items = getCart();
  if (!items.length || items.some(item => item.review)) return;
  const createdAt = new Date().toISOString();
  const productSubtotal = subtotal(items);
  currentOrder = {
    id: "CM-" + Date.now().toString(36).slice(-6).toUpperCase(),
    createdAt, items: items.map(({ id, name, qty, price, option }) => ({ id, name, qty, price, option })),
    subtotal: productSubtotal, deliveryFee,
    total: (Math.round(productSubtotal * 100) + Math.round(deliveryFee * 100)) / 100,
    fulfillment,
    schedule,
    progress: 0,
    branch: branchLabel(branch()), status: "Pedido de prueba",
  };
  // La demostración conserva solo el historial local de artículos, sin dirección ni contacto.
  orders = [currentOrder, ...orders];
  localWrite("orders", orders);
  cartLines = [];
  localWrite("cart", cartLines);
  cartBranchReview = false;
  localWrite("cart-branch-review", false);
  location.hash = "#/confirmacion";
}

window.addEventListener("hashchange", event => {
  const previous = new URL(event.oldURL).hash;
  const next = new URL(event.newURL).hash;
  rollFilter = "";
  if (!previous.startsWith("#/menu") || !next.startsWith("#/menu")) {
    searchText = "";
    sortOrder = "featured";
    availabilityFilter = "";
  }
  render();
  if (!(previous.startsWith("#/menu") && next.startsWith("#/menu"))) {
    $("#main").focus({preventScroll: true});
    window.scrollTo(0, 0);
  }
  if (focusSearchOnMenu && next === "#/menu") {
    focusSearchOnMenu = false;
    $("#search")?.focus();
  }
});

showFooter();
render();
