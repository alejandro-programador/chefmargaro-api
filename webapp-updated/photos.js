((scope) => {
  "use strict";

  // [ancho original, alto original, izquierda, arriba, derecha, abajo].
  // Límites medidos con alfa ≥ 24; las fotos se renderizan desde los originales.
  const geometry = {
    "combo/12": [1080, 1080, 108, 221, 920, 924],
    "combo/13": [1080, 1080, 191, 295, 859, 856],
    "combo/14": [1080, 1080, 19, 105, 1061, 1024],
    "combo/15": [1080, 1080, 47, 69, 1032, 1010],
    "combo/16": [1080, 1080, 26, 109, 1053, 1043],
    "combo/17": [1080, 1080, 28, 185, 1017, 853],
    "combo/18": [1080, 1080, 131, 226, 890, 855],
    "combo/19": [1080, 1080, 220, 236, 860, 818],
    "combo/20": [1080, 1080, 63, 254, 1016, 872],
    "combo/21": [1080, 1080, 124, 244, 957, 950],
    "combo/22": [1080, 1080, 194, 281, 827, 859],
    "combo/32": [1080, 1080, 32, 113, 1006, 1032],
    "extra/7": [1080, 1080, 76, 324, 1005, 829],
    "extra/8": [1080, 1080, 28, 226, 1054, 909],
    "extra/9": [1600, 1600, 190, 237, 1401, 1399],
    "extra/15": [1080, 1080, 29, 226, 1053, 909],
    "extra/17": [1080, 1080, 26, 53, 1054, 1031],
    "extra/21": [1080, 1080, 140, 214, 915, 858],
    "extra/22": [1080, 1080, 0, 42, 1080, 1038],
    "extra/24": [1080, 1080, 0, 42, 1080, 1038],
    "extra/25": [1080, 1080, 0, 40, 1080, 1038],
    "extra/26": [900, 838, 0, 0, 899, 838],
    "extra/27": [878, 808, 1, 1, 876, 807],
    "extra/39": [1080, 1080, 92, 355, 988, 833],
    "extra/40": [1080, 1080, 384, 3, 697, 1074],
    "extra/41": [500, 500, 186, 71, 314, 457],
    "extra/42": [512, 512, 196, 62, 317, 472],
    "extra/43": [500, 500, 201, 36, 318, 464],
    "extra/44": [500, 500, 197, 68, 307, 434],
    "extra/45": [1080, 1080, 40, 261, 1048, 913],
  };

  const escape = value => String(value ?? "").replace(/[&<>"']/g, char =>
    ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[char]);

  function render(product, {decorative = false, eager = false, className = ""} = {}) {
    if (!product?.photo) return "";
    const id = String(product.path ?? product.id ?? "").replace(/^\//, "");
    const [width, height, left, top, right, bottom] = geometry[id] ?? [1080, 1080, 0, 0, 1080, 1080];
    const byWidth = (100 * width / (right - left)).toFixed(5);
    const byHeight = (100 * width / (bottom - top)).toFixed(5);
    const offsetX = (-50 * (left + right) / width).toFixed(5);
    const offsetY = (-50 * (top + bottom) / height).toFixed(5);
    const style = "--fit-w:" + byWidth + ";--fit-h:" + byHeight + ";--fit-x:" + offsetX + "%;--fit-y:" + offsetY + "%";
    return '<span class="photo-fit" style="' + style + '">' +
      '<img class="fit-product-image ' + escape(className) + '" src="' + escape(product.photo) +
      '" alt="' + (decorative ? "" : escape(product.name)) + '" width="' + width + '" height="' + height +
      '" loading="' + (eager ? "eager" : "lazy") + '" decoding="async"></span>';
  }

  scope.ProductPhoto = { render };
})(window);
