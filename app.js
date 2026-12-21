// GitHub Pages can only run the browser demo. The PHP site keeps its own sessions.
const DEMO = window.location.hostname.endsWith(".github.io");
// The live PHP site (HTTPS). Used by the GitHub Pages demo for login/register links.
// TODO after deployment: replace with your InfinityFree address.
const LIVE_SITE = "https://krafborneo.infinityfreeapp.com";

// ===== Helpers =====
const $ = (id) => document.getElementById(id);
const money = (n) => "RM" + Number(n).toFixed(2);
const el = (tag, text = "", cls = "") =>
  Object.assign(document.createElement(tag), { textContent: text, className: cls });

// ===== Sample products =====
const SAMPLE = [
  [
    "Pua Kumbu",
    "Table Runner:189.9:15,Wall Hanging:250:8,Cushion Cover:89:20,Small Textile:120:12,Gift Set:299:5",
    "Pua Kumbu ",
  ],
  [
    "Beadwork",
    "Traditional Beaded Necklace:75:25,Beaded Bracelet:25:40,Beaded Earrings:35:30,Beaded Keychain:15:50,Beaded Bag Decoration:45:18",
    "",
  ],
  [
    "Wood Carvings",
    "Wooden Tribal Mask:180:7,Hand-carved Wooden Bowl:95:14,Wooden Orangutan Figure:65:16,Traditional Wooden Shield:220:4,Wooden Key Holder:55:22",
    "",
  ],
  [
    "Pottery",
    "Handmade Pottery Vase:130:10,Traditional Clay Pot:85:12,Ceramic Souvenir Cup:40:28,Decorative Pottery Bowl:70:17,Mini Pottery Set:110:9",
    "",
  ],
]
  .flatMap(([category, list, prefix]) =>
    list.split(",").map((s) => {
      const [name, price, stock] = s.split(":");
      return { name: prefix + name, category, price: +price, stock: +stock };
    }),
  )
  .map((p, i) => ({ id: i + 1, ...p }));
const productImages = [
  "pua-kumbu-runner.jpg",
  "pua-kumbu-wall.jpg",
  "pua-kumbu-cushion.jpg",
  "pua-kumbu-small.jpg",
  "pua-kumbu-gift.jpg",

  "bead-necklace.jpg",
  "bead-bracelet.jpg",
  "bead-earrings.jpg",
  "bead-keychain.jpg",
  "bead-bag-decoration.jpg",

  "wooden-mask.jpg",
  "wooden-bowl.jpg",
  "wooden-orangutan.jpg",
  "wooden-shield.jpg",
  "wooden-key-holder.jpg",

  "pottery-vase.jpg",
  "clay-pot.jpg",
  "ceramic-cup.jpg",
  "pottery-bowl.jpg",
  "mini-pottery-set.jpg"
];

SAMPLE.forEach((product, index) => {
  product.image = productImages[index];
});

// ===== API requests =====
async function getJSON(url, signal) {
  const res = await fetch(url, { signal, headers: { Accept: "application/json" } });
  if (!res.ok) throw new Error("Request failed: " + res.status);
  return res.json();
}

// ===== Cart storage =====
// The cart keeps a copy for display only. The server must recheck price and stock.
const cartKey = DEMO ? "krafborneo.demo.cart" : "cart";
let cart = [];
try {
  const saved = JSON.parse(localStorage.getItem(cartKey));
  if (Array.isArray(saved)) cart = saved;
} catch {}
if (DEMO) {
  // Use the current sample prices and stock, even after a catalogue update.
  cart = cart.flatMap((item) => {
    const product = SAMPLE.find((p) => p.id === item?.id);
    if (!product || !product.stock || !Number.isInteger(item.qty) || item.qty < 1) return [];
    return [{ ...product, qty: Math.min(item.qty, product.stock) }];
  });
}
function saveCart() {
  try {
    localStorage.setItem(cartKey, JSON.stringify(cart));
  } catch {}
  const countEl = $("count");
  if (countEl) {
    countEl.textContent = cart.reduce((n, i) => n + i.qty, 0);
  }
}

// ===== Shop page: search, filters and pagination =====
let page = 1,
  controller;
function sampleProducts() {
  const [min, max] = ($("price")?.value || "0-99999.99").split("-").map(Number);
  const q = ($("q")?.value || "").trim().toLowerCase();
  const cat = $("category")?.value || "";
  const sort = $("sort")?.value || "asc";
  const all = SAMPLE.filter(
    (p) =>
      p.name.toLowerCase().includes(q) &&
      (!cat || p.category === cat) &&
      p.price >= min &&
      p.price <= max,
  ).sort((a, b) => (sort === "asc" ? a.price - b.price : b.price - a.price));
  return {
    items: all.slice((page - 1) * 8, page * 8),
    pages: Math.max(1, Math.ceil(all.length / 8)),
  };
}

async function loadProducts() {
  controller?.abort();
  controller = new AbortController();
  const params = new URLSearchParams({
    q: ($("q")?.value || "").trim(),
    category: $("category")?.value || "",
    price: $("price")?.value || "",
    sort: $("sort")?.value || "asc",
    page,
  });
  try {
    const data = DEMO
      ? sampleProducts()
      : await getJSON("api/products.php?" + params, controller.signal);
    const items = Array.isArray(data.items) ? data.items : [];
    const pages = Math.max(1, Number(data.pages) || 1);
    if ($("status")) {
      $("status").textContent = items.length
        ? ""
        : "No products match. Try another search or filter.";
    }
    $("products")?.replaceChildren(...items.map(productCard));
    if ($("pageinfo")) $("pageinfo").textContent = `Page ${page} of ${pages}`;
    if ($("prev")) $("prev").disabled = page <= 1;
    if ($("next")) $("next").disabled = page >= pages;
  } catch (e) {
    if (e.name !== "AbortError" && $("status")) {
      $("status").textContent = "Products could not be loaded. Please try again.";
    }
  }
}

function productCard(p) {
  const card = el("article", "", "card"),
    photo = el("div", "", "photo"),
    img = el("img");
  img.alt = p.name;
  img.onerror = () => photo.replaceChildren("Product photo");
  const file = p.image || p.name.toLowerCase().replaceAll(" ", "-") + ".jpg";
  img.src = (String(file).startsWith("up_") ? "uploads/products/" : "images/") + file;
  if (DEMO) {
    photo.append(img);
  } else {
    // Clicking the photo or name opens the product details page.
    const link = el("a");
    link.href = "product.php?id=" + encodeURIComponent(p.id);
    link.append(img);
    photo.append(link);
  }
  const button = el("button", p.stock > 0 ? "Add to cart" : "Out of stock", "primary");
  button.disabled = p.stock < 1;
  const buy = el("button", "Buy now");
  buy.disabled = p.stock < 1;
  // Public users may fill the cart; login is required only at checkout (brief, Section 2).
  button.onclick = () => {
    if (!addToCart(p)) return;
    if ($("status")) $("status").textContent = p.name + " is in your cart.";
  };
  buy.onclick = () => {
    if (!addToCart(p)) return;
    location.href = "cart.html?pay=1";
  };
  const actions = el("div", "", "actions");
  actions.append(button, buy);
  const title = el("h3");
  if (DEMO) {
    title.textContent = p.name;
  } else {
    const a = el("a", p.name);
    a.href = "product.php?id=" + encodeURIComponent(p.id);
    title.append(a);
  }
  const stockNote = el("p", p.stock > 0 ? (p.stock <= 5 ? "Only " + p.stock + " left" : "In stock") : "Out of stock", "muted-text");
  card.append(photo, title, el("p", p.category), el("strong", money(p.price)), stockNote, actions);
  return card;
}

// ===== Cart page =====
function showCart() {
  const cartEl = $("cart");
  const totalEl = $("total");
  if (!cartEl || !totalEl) return;
  cartEl.replaceChildren(
    ...cart.map((item) => {
      const row = el("div", "", "row"),
        qty = el("input"),
        remove = el("button", "Remove");
      Object.assign(qty, {
        type: "number",
        min: 1,
        max: item.stock,
        value: item.qty,
        ariaLabel: "Quantity of " + item.name,
      });
      qty.onchange = () => {
        item.qty = Math.min(item.stock, Math.max(1, Math.floor(+qty.value) || 1));
        qty.value = item.qty;
        saveCart();
        updateCartTotal();
      };
      remove.onclick = () => {
        cart = cart.filter((i) => i !== item);
        saveCart();
        showCart();
      };
      row.append(el("b", item.name), el("span", money(item.price)), qty, remove);
      return row;
    }),
  );
  if (!cart.length) {
    cartEl.textContent = "Your cart is empty. Add something from the shop.";
  }
  updateCartTotal();
}
function updateCartTotal() {
  const sum = cart.reduce((n, i) => n + i.price * i.qty, 0);
  $("total").textContent = money(sum) + (cart.length ? " + shipping" : "");
  if ($("status") && cart.length) {
    $("status").textContent = sum < 20 ? "Minimum order is RM20.00 before shipping."
      : sum >= 300 ? "You qualify for free shipping." : "Add " + money(300 - sum) + " more for free shipping.";
  }
  if ($("checkout")) $("checkout").disabled = cart.length === 0;
}

// ===== Admin dashboard =====
const charts = {};
function draw(id, type, obj) {
  if (!window.Chart || !$(id)) return;
  charts[id]?.destroy();
  const isSales = id !== "byStatus";
  charts[id] = new Chart($(id), {
    type,
    data: {
      labels: Object.keys(obj || {}),
      datasets: [
        {
          label: isSales ? "Sales (RM)" : "Orders",
          data: Object.values(obj || {}),
          backgroundColor: ["#7a1f2b", "#1c1b29", "#e3a21a", "#6a6877", "#c9c7d0"],
          borderColor: "#7a1f2b",
          borderRadius: type === "bar" ? 4 : 0,
          maxBarThickness: type === "bar" ? 60 : undefined,
        },
      ],
    },
    options: {
      responsive: true,
      scales: isSales && type === "bar"
        ? {
            y: {
              beginAtZero: true,
              ticks: {
                callback: (v) => "RM" + v,
              },
            },
          }
        : undefined,
    },
  });
}

// Made-up sales records, used only in demo mode.
function sampleStats() {
  const statuses = [
    "Completed",
    "Processing",
    "Confirmed",
    "Pending Payment",
    "Cancelled",
  ];
  const fromVal = $("from")?.value || "";
  const toVal = $("to")?.value || "";
  const catVal = $("category")?.value || "";
  const orders = Array.from({ length: 36 }, (_, i) => ({
    date: `2026-${String(7 + (i % 6)).padStart(2, "0")}-10`,
    p: SAMPLE[(i * 7) % 20],
    status: statuses[(i * 3) % 5],
  })).filter(
    (o) =>
      (!fromVal || o.date >= fromVal) &&
      (!toVal || o.date <= toVal) &&
      (!catVal || o.p.category === catVal),
  );
  const s = {
    sales: 0,
    transactions: orders.length,
    members: 18,
    overTime: {},
    byCategory: {},
    byStatus: {},
  };
  const products = SAMPLE.filter(
    (p) => !catVal || p.category === catVal,
  );
  s.products = products.length;
  s.lowStock = products.filter((p) => p.stock <= 8);
  for (const o of orders.sort((a, b) => a.date.localeCompare(b.date))) {
    s.byStatus[o.status] = (s.byStatus[o.status] || 0) + 1;
    if (o.status !== "Completed") continue;
    s.sales += o.p.price;
    s.overTime[o.date] = (s.overTime[o.date] || 0) + o.p.price;
    s.byCategory[o.p.category] = (s.byCategory[o.p.category] || 0) + o.p.price;
  }
  return s;
}

async function loadStats() {
  const params = new URLSearchParams({
    from: $("from")?.value || "",
    to: $("to")?.value || "",
    category: $("category")?.value || "",
    status: $("order-status")?.value || "",
  });
  try {
    const s = DEMO ? sampleStats() : await getJSON("api/stats.php?" + params);
    const lowStock = Array.isArray(s.lowStock) ? s.lowStock : [];
    if ($("status")) {
      $("status").textContent = DEMO ? "Sample data for demonstration." : "";
    }
    $("stats")?.replaceChildren(
      ...[
        ["Total sales", money(s.sales || 0)],
        ["Transactions", s.transactions || 0],
        ["Members", s.members || 0],
        ["Products", s.products || 0],
        ["Low stock", lowStock.length],
      ].map(([label, value]) => {
        const box = el("div", label);
        box.append(el("strong", value));
        return box;
      }),
    );
    $("low")?.replaceChildren(
      ...lowStock.map((p) => el("li", `${p.name}: ${p.stock} left`)),
    );
    draw("overTime", "bar", s.overTime);
    draw("byCategory", "bar", s.byCategory);
    draw("byStatus", "doughnut", s.byStatus);
  } catch {
    if ($("status")) {
      $("status").textContent = "The dashboard could not be loaded. Please try again.";
    }
  }
}

// ===== Session, shared header and footer =====
const esc = (s) =>
  String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
const session = DEMO
  ? Promise.resolve({ logged_in: false })
  : fetch("api/session.php", { headers: { Accept: "application/json" } })
      .then((r) => r.json())
      .catch(() => ({ logged_in: false, csrf: "" }));
const STATES = ["Johor","Kedah","Kelantan","Melaka","Negeri Sembilan","Pahang","Penang","Perak","Perlis","Sabah","Sarawak","Selangor","Terengganu","Kuala Lumpur","Labuan","Putrajaya"];
const svg = (d) =>
  `<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
const ICON = {
  mail: '<path d="M3 6h18v12H3zM3 6l9 7 9-7"/>',
  phone: '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
  pin: '<path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
  ig: '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8"/>',
  fb: '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z"/>',
  wa: '<path d="M4 20l1.3-4A8 8 0 1 1 8 18.7z"/><path d="M9 9c0 3 3 6 6 6l1-1.5-2-1-1 .8c-1-.5-1.8-1.3-2.3-2.3l.8-1-1-2z"/>',
};

// GitHub Pages uses a separate guest endpoint. No login cookies are shared.
function setupGuestInquiry(form) {
  const api = LIVE_SITE + "/api/guest-inquiry.php";
  const status = $("inq-msg");
  const button = form.querySelector("button");
  const fields = ["name", "email", "message"].map(key => form.elements.namedItem(key));
  const retry = el("button", "Check connection");
  retry.type = "button";
  retry.hidden = true;
  const preview = el("div");
  preview.style.whiteSpace = "pre-wrap";
  preview.style.overflowWrap = "anywhere";
  status.after(preview, retry);
  let online = false;

  async function request(body) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 12000);
    try {
      const response = await fetch(api, {
        method: body ? "POST" : "GET", body, credentials: "omit", redirect: "error",
        cache: "no-store", signal: controller.signal, headers: { Accept: "application/json" }
      });
      const data = await response.json();
      if (!response.ok || !data) throw new Error("Inquiry service unavailable");
      return data;
    } finally {
      clearTimeout(timer);
    }
  }

  async function checkConnection() {
    retry.hidden = true;
    button.disabled = true;
    button.textContent = "Checking connection…";
    preview.textContent = "";
    status.textContent = "";
    try {
      online = (await request()).ready === true;
    } catch {
      online = false;
    }
    button.textContent = online ? "Send inquiry" : "Preview inquiry";
    status.textContent = online ? "" : "Preview only. The store is offline for inquiries. Use sample details. Nothing will be sent.";
    retry.hidden = online;
    button.disabled = false;
  }

  retry.onclick = checkConnection;
  form.oninput = () => {
    preview.textContent = "";
    if (online && !button.disabled) status.textContent = "";
  };
  form.onsubmit = async event => {
    event.preventDefault();
    if (button.disabled) return;
    const [name, email, message] = fields.map(field => field.value.trim());
    if (Array.from(name).length < 2 || Array.from(message).length < 10 || !email) {
      status.textContent = "Enter a name of at least 2 characters, a valid email and a message of at least 10 characters.";
      return;
    }
    if (!online) {
      status.textContent = "Preview only. Nothing was sent or saved.";
      preview.textContent = name + " <" + email + ">\n" + message;
      return;
    }
    const body = new FormData(form);
    fields.forEach(field => { field.readOnly = true; });
    button.disabled = true;
    status.textContent = "Sending…";
    try {
      const data = await request(body);
      if (data.saved !== true) throw new Error("Unconfirmed inquiry");
      form.reset();
      status.textContent = "Thank you. Your inquiry was saved.";
    } catch {
      status.textContent = "We could not confirm delivery. Your message is still here. Check with the store before sending again.";
      retry.hidden = false;
    } finally {
      fields.forEach(field => { field.readOnly = false; });
      button.disabled = false;
    }
  };
  checkConnection();
}

function renderChrome() {
  const here = location.pathname.split("/").pop() || "index.html";
  const hd = $("site-header");
  if (hd) {
    hd.innerHTML = `<a class="skip-link" href="#main">Skip to content</a>
<header><a class="brand" href="index.html"><img src="logo.svg" alt="KRAFBORNEO - Sarawak Crafts Online Store" width="300" height="74"></a>
<nav aria-label="Main"><a href="index.html"${here === "index.html" ? ' aria-current="page"' : ""}>Shop</a>
<a href="cart.html"${here === "cart.html" ? ' aria-current="page"' : ""}>Cart (<span id="count">0</span>)</a>
<span id="account">
  <a href="${DEMO ? LIVE_SITE + "/" : ""}login.php">Login</a>
  <a href="${DEMO ? LIVE_SITE + "/" : ""}register.php">Register</a>
</span></nav></header>
<div class="stripe"></div>
<section class="hero"><p class="tag">Heritage woven by hand, from the heart of Borneo.</p>
<p>KRAFBORNEO is Sarawak's online craft store. We bring Pua Kumbu textiles, beadwork, wood carvings and pottery from local artisans to your door, so every purchase helps keep Borneo's living heritage alive.</p></section>`;
    saveCart();
  }

  session.then((s) => {
    const a = $("account");
    if (!a || !s.logged_in || !s.user) return;
    a.innerHTML =
      (s.user.role === "admin"
        ? '<a href="admin.php">Dashboard</a><a href="admin-manage.php">Manage</a>'
        : '<a href="orders.php">My Orders</a><a href="profile.php">Profile</a>') +
      `<span>Hi, ${esc(String(s.user.full_name || "").split(" ")[0])}</span><a href="logout.php">Logout</a>`;
  });

  const ft = $("site-footer");
  if (ft) {
    ft.innerHTML = `<footer><div class="foot">
<section><h2>Contact us</h2>
<a class="contact-card" href="mailto:hello@krafborneo.example">${svg(ICON.mail)}<span>hello@krafborneo.example</span></a>
<a class="contact-card" href="tel:+60823000000">${svg(ICON.phone)}<span>+60 82-300 000</span></a>
<a class="contact-card" href="https://maps.google.com/?q=Kuching,Sarawak" target="_blank" rel="noopener">${svg(ICON.pin)}<span>Kuching, Sarawak, Malaysia<br>Open Mon to Sat, 9am to 6pm</span></a>
<div class="icons"><a class="icon" href="https://www.facebook.com/" target="_blank" rel="noopener" aria-label="KRAFBORNEO on Facebook">${svg(ICON.fb)}</a>
<a class="icon" href="https://www.instagram.com/" target="_blank" rel="noopener" aria-label="KRAFBORNEO on Instagram">${svg(ICON.ig)}</a>
<a class="icon" href="https://wa.me/60823000000" target="_blank" rel="noopener" aria-label="Chat on WhatsApp">${svg(ICON.wa)}</a></div></section>
<section><h2>Send us an inquiry</h2>
<form class="inq" id="inq" method="post">
<label>Your name<input name="name" required minlength="2" maxlength="100" autocomplete="name"></label>
<label>Email<input type="email" name="email" required maxlength="100" autocomplete="email"></label>
<label>Message (10–1000 characters)<textarea name="message" required minlength="10" maxlength="1000" rows="4"></textarea></label>
<button class="primary">Send inquiry</button></form>
<p id="inq-msg" role="status"></p></section></div>
<p class="copy">&copy; 2026 KRAFBORNEO. Sarawak Crafts Online Store. Project 2 TMN3223.</p></footer>`;
    if (DEMO) {
      setupGuestInquiry($("inq"));
      return;
    }
    $("inq").onsubmit = async (e) => {
      e.preventDefault();
      const f = e.target, m = $("inq-msg"), fd = new FormData(f);
      fd.append("csrf", (await session).csrf || "");
      m.textContent = "Sending...";
      try {
        const r = await fetch("api/inquiry.php", { method: "POST", body: fd });
        const d = await r.json();
        m.textContent = d.message || d.error || "Done.";
        if (r.ok) f.reset();
      } catch {
        m.textContent = "Could not send your inquiry. Please try again.";
      }
    };
  }
}

// ===== Login gate and cart helpers =====
async function requireLogin(next) {
  const s = await session;
  if (!s.logged_in) {
    location.href = "login.php?need=1&next=" + encodeURIComponent(next);
    return false;
  }
  return true;
}
function addToCart(p) {
  const item = cart.find((i) => i.id === p.id);
  if (!item) cart.push({ id: p.id, name: p.name, price: +p.price, stock: +p.stock, qty: 1 });
  else if (item.qty < p.stock) item.qty++;
  else {
    if ($("status")) $("status").textContent = "Your cart already contains all available stock for " + p.name + ".";
    return false;
  }
  saveCart();
  return true;
}

// GitHub Pages only. Never request card details or submit a PHP payment form.
function previewCheckout() {
  const d = document.createElement("dialog");
  const title = el("h2", "Checkout preview");
  title.id = "preview-title";
  d.setAttribute("aria-labelledby", title.id);
  d.append(title, el("p", "Sample order only. No payment or order will be sent.", "notice"));
  for (const item of cart) {
    const row = el("div", "", "row");
    row.append(el("b", item.name), el("span", item.qty + " × " + money(item.price)));
    d.append(row);
  }
  const total = money(cart.reduce((sum, item) => sum + item.price * item.qty, 0));
  const buttons = el("div", "", "actions");
  const cancel = el("button", "Back to cart");
  const confirm = el("button", "Finish demo order", "primary");
  cancel.onclick = () => d.close();
  confirm.onclick = () => {
    cart = [];
    saveCart();
    showCart();
    $("status").textContent = "Demo complete. Sample total " + total + ". No order was sent or payment taken.";
    d.close();
  };
  buttons.append(cancel, confirm);
  d.append(el("p", "Total " + total, "total"), buttons);
  d.onclose = () => d.remove();
  document.body.append(d);
  d.showModal();
}

// ===== Payment pop-up (mock payment) =====
async function openPay() {
  if (!cart.length) return;
  if (DEMO) return previewCheckout();
  if (!(await requireLogin("cart.html"))) return;
  const s = await session, u = s.user || {};
  $("pay")?.remove();
  const d = document.createElement("dialog");
  d.id = "pay";
  d.setAttribute("aria-labelledby", "pay-title");
  const total = cart.reduce((n, i) => n + i.price * i.qty, 0);
  d.innerHTML = `<form method="post" action="checkout.php" class="pay-grid" id="payform">
<h2 id="pay-title">Checkout</h2>
<input type="hidden" name="csrf" value="${esc(s.csrf)}">
<input type="hidden" name="cart" value="${esc(JSON.stringify(cart.map((i) => ({ id: i.id, qty: i.qty }))))}">
<div>${cart.map((i) => `<div class="row"><b>${esc(i.name)}</b><span>${i.qty} x ${money(i.price)}</span></div>`).join("")}
<p class="total">Total <strong>${money(total)}</strong></p></div>
<fieldset class="pay-grid"><legend>Buyer details</legend>
<label>Full name<input value="${esc(u.full_name)}" readonly></label>
<label>Email<input value="${esc(u.email)}" readonly></label>
<label>Contact number<input value="${esc(u.phone)}" readonly></label></fieldset>
<fieldset class="pay-grid"><legend>Delivery address</legend>
<label>Address<input name="address" required minlength="10" maxlength="200" value="${esc(u.delivery_address)}"></label>
<label>Postcode<input name="postcode" required pattern="\\d{5}" maxlength="5" value="${esc(u.postcode)}"></label>
<label>City<input name="city" required minlength="2" maxlength="80" value="${esc(u.city)}"></label>
<label>State<select name="state" required>${STATES.map((x) => `<option${x === u.state ? " selected" : ""}>${esc(x)}</option>`).join("")}</select></label></fieldset>
<fieldset class="pay-grid"><legend>Payment method</legend>
<label>Method<select name="method" id="pm"><option>FPX Online Banking</option><option>Credit/Debit Card</option><option>E-Wallet</option><option>DuitNow QR</option><option>Test: failed payment</option></select></label>
<div class="pay-grid" data-m="FPX Online Banking" hidden><label>Bank<select name="bank"><option>Maybank2u</option><option>CIMB Clicks</option><option>Public Bank</option><option>RHB Now</option><option>Bank Islam</option></select></label></div>
<div class="pay-grid" data-m="Credit/Debit Card" hidden>
<label>Card number<input name="card_number" required inputmode="numeric" pattern="\\d{4} ?\\d{4} ?\\d{4} ?\\d{4}" placeholder="4111 1111 1111 1111" autocomplete="off"></label>
<label>Expiry (MM/YY)<input name="card_expiry" required pattern="(0[1-9]|1[0-2])/\\d{2}" placeholder="08/28" autocomplete="off"></label>
<label>CVV<input name="card_cvv" required pattern="\\d{3,4}" maxlength="4" inputmode="numeric" autocomplete="off"></label></div>
<div class="pay-grid" data-m="E-Wallet" hidden><label>Wallet<select name="ewallet"><option>Touch 'n Go eWallet</option><option>GrabPay</option><option>Boost</option><option>ShopeePay</option></select></label></div>
<div class="pay-grid" data-m="DuitNow QR" hidden style="text-align:center;">
<p class="muted-text">Scan the DuitNow QR code below to complete your payment.</p>
<img src="assets/duitnow-qr.png" alt="DuitNow QR Payment" style="max-width:180px;margin:0 auto;border-radius:8px;"></div>
<p data-m="Test: failed payment" hidden>This option simulates a declined payment, so you can see the order roll back.</p>
<p class="notice">Mock payment only. No money is charged. Do not enter real card details; card fields are never sent to the server.</p></fieldset>
<div class="row"><button class="primary" id="paybtn">Pay ${money(total)}</button><button type="button" id="pay-cancel">Cancel</button></div>
</form>`;
  document.body.append(d);
  const pm = d.querySelector("#pm");
  const sync = () =>
    d.querySelectorAll("[data-m]").forEach((x) => {
      const on = x.dataset.m === pm.value;
      x.hidden = !on;
      x.style.display = on ? "" : "none";
      x.querySelectorAll("input,select").forEach((i) => (i.disabled = !on));
    });
  pm.onchange = sync;
  sync();
  d.querySelector("#pay-cancel").onclick = () => d.close();
  d.querySelector("#payform").onsubmit = () => {
    d.querySelector("#paybtn").disabled = true;
    d.querySelector("#paybtn").textContent = "Processing payment...";
  };
  d.showModal();
}

// Refresh the badge and rows when the browser restores an older cart page.
window.addEventListener("pageshow", (e) => {
  if (DEMO && e.persisted) location.reload();
});

// Product details page: the "Add to cart" button carries the product data.
document.querySelectorAll("[data-add]").forEach((b) => {
  b.addEventListener("click", () => {
    let p;
    try { p = JSON.parse(b.dataset.add); } catch { return; }
    if (addToCart(p) && $("status")) $("status").textContent = p.name + " is in your cart.";
  });
});

// ===== Start the current page =====
renderChrome();
saveCart();
const view = document.body.dataset.page;
if (view === "shop") {
  let timer;
  $("filters").oninput = () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      page = 1;
      loadProducts();
    }, 250);
  };
  $("prev").onclick = () => {
    page--;
    loadProducts();
  };
  $("next").onclick = () => {
    page++;
    loadProducts();
  };
  loadProducts();
}
if (view === "cart") {
  showCart();
  const checkout = $("checkout");
  checkout.removeAttribute("onclick");
  checkout.onclick = openPay;
  if (DEMO) checkout.textContent = "Preview checkout";
  const url = new URL(location.href);
  if (url.searchParams.get("pay") === "1") {
    url.searchParams.delete("pay");
    history.replaceState(null, "", url);
    openPay();
  }
}
if (view === "admin") {
  $("filters").onchange = loadStats;
  loadStats();
}
