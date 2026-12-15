// app.js: Boutique Header (Kraf Borneo Logo + Tagline), Footer (Contact Boxes + Inquiry Form),
// Login-Gated Cart, Pop-up Mock Payment Modal, Product Catalog & Admin Dashboard.
const DEMO = false;

// ===== Helpers =====
const $ = (id) => document.getElementById(id);
const money = (n) => "RM" + Number(n).toFixed(2);
const el = (tag, text = "", cls = "") =>
  Object.assign(document.createElement(tag), { textContent: text, className: cls });

function craftFallbackSvg(category) {
  const palettes = {
    "Pua Kumbu": ["#7a1f2b", "#e3a21a", "#1c1b29"],
    "Beadwork": ["#1c1b29", "#e3a21a", "#7a1f2b"],
    "Wood Carvings": ["#5e3018", "#d99b52", "#1c1b29"],
    "Pottery": ["#8c4a27", "#e3a21a", "#2b2a3c"],
  };
  const [c1, c2, c3] = palettes[category] || ["#7a1f2b", "#e3a21a", "#1c1b29"];
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300" viewBox="0 0 400 300">
    <rect width="400" height="300" fill="${c3}"/>
    <path d="M0 28 H400 M0 272 H400" stroke="${c2}" stroke-width="5" stroke-dasharray="14 8"/>
    <polygon points="200,46 276,150 200,254 124,150" fill="${c1}" stroke="${c2}" stroke-width="4"/>
    <polygon points="200,82 246,150 200,218 154,150" fill="none" stroke="#fff" stroke-width="2.5"/>
    <circle cx="200" cy="150" r="13" fill="${c2}"/>
    <text x="200" y="290" fill="#fff" font-family="sans-serif" font-size="13" text-anchor="middle">${category}</text>
  </svg>`;
  return "data:image/svg+xml;charset=UTF-8," + encodeURIComponent(svg);
}

// ===== API requests =====
async function getJSON(url, signal) {
  const res = await fetch(url, { signal, headers: { Accept: "application/json" } });
  if (!res.ok) throw new Error("Request failed: " + res.status);
  return res.json();
}

// ===== Cart storage =====
let cart = [];
try {
  cart = JSON.parse(localStorage.getItem("cart")) || [];
} catch {}
function saveCart() {
  try {
    localStorage.setItem("cart", JSON.stringify(cart));
  } catch {}
  const cnt = $("count");
  if (cnt) cnt.textContent = cart.reduce((n, i) => n + i.qty, 0);
}

// ===== Shop page: search, filters and pagination =====
let page = 1,
  controller;

async function loadProducts() {
  controller?.abort();
  controller = new AbortController();
  const params = new URLSearchParams({
    q: $("q").value.trim(),
    category: $("category").value,
    price: $("price").value,
    sort: $("sort").value,
    page,
  });
  try {
    const data = await getJSON("api/products.php?" + params, controller.signal);
    $("status").textContent = data.items.length
      ? ""
      : "No crafts match. Try another search or filter.";
    $("products").replaceChildren(...data.items.map(productCard));
    $("pageinfo").textContent = `Page ${page} of ${data.pages}`;
    $("prev").disabled = page <= 1;
    $("next").disabled = page >= data.pages;
  } catch (e) {
    if (e.name !== "AbortError")
      $("status").textContent = "Products could not be loaded. Please check your database connection.";
  }
}

function productCard(p) {
  const card = el("article", "", "card"),
    photo = el("div", "", "photo"),
    img = el("img");
  img.alt = p.name;
  img.onerror = () => {
    img.onerror = null;
    img.src = craftFallbackSvg(p.category);
  };
  img.src = "images/" + (p.image || p.name.toLowerCase().replaceAll(" ", "-") + ".jpg");
  photo.append(img);

  const meta = el("div", "", "card-meta");
  meta.append(
    el("span", p.category, "badge-cat"),
    el("span", p.stock > 0 ? `${p.stock} left` : "Out of stock")
  );

  const button = el("button", p.stock > 0 ? "Add to Cart" : "Out of Stock", "primary");
  button.disabled = p.stock < 1;
  const buy = el("button", "Buy Now", "secondary-outline");
  buy.disabled = p.stock < 1;

  button.onclick = async () => {
    if (!(await requireLogin("index.html"))) return;
    addToCart(p);
    $("status").textContent = p.name + " added to your cart.";
  };
  buy.onclick = async () => {
    if (!(await requireLogin("cart.html"))) return;
    addToCart(p);
    location.href = "cart.html?pay=1";
  };

  const actions = el("div", "", "actions");
  actions.append(button, buy);
  card.append(
    photo,
    meta,
    el("h3", p.name),
    el("p", p.description || ""),
    el("strong", money(p.price)),
    actions
  );
  return card;
}

// ===== Cart page =====
function showCart() {
  $("cart").replaceChildren(
    ...cart.map((item) => {
      const row = el("div", "", "row"),
        qty = el("input"),
        remove = el("button", "Remove", "secondary-outline");
      Object.assign(qty, {
        type: "number",
        min: 1,
        max: item.stock,
        value: item.qty,
        ariaLabel: "Quantity of " + item.name,
      });
      qty.onchange = () => {
        item.qty = Math.min(item.stock, Math.max(1, Math.floor(+qty.value) || 1));
        saveCart();
        showCart();
      };
      remove.onclick = () => {
        cart = cart.filter((i) => i !== item);
        saveCart();
        showCart();
      };
      row.append(el("b", item.name), el("span", money(item.price)), qty, remove);
      return row;
    })
  );
  if (!cart.length)
    $("cart").textContent = "Your cart is empty. Explore authentic Sarawak crafts in the shop.";
  $("total").textContent = money(cart.reduce((n, i) => n + i.price * i.qty, 0));
}

// ===== Admin dashboard =====
const charts = {};
function draw(id, type, obj) {
  if (!window.Chart) return;
  charts[id]?.destroy();
  charts[id] = new Chart($(id), {
    type,
    data: {
      labels: Object.keys(obj),
      datasets: [
        {
          label: id === "byStatus" ? "Orders" : "Sales (RM)",
          data: Object.values(obj),
          backgroundColor: ["#7a1f2b", "#1c1b29", "#e3a21a", "#6a6877", "#c9c7d0"],
          borderColor: "#7a1f2b",
        },
      ],
    },
  });
}

async function loadStats() {
  const params = new URLSearchParams({
    from: $("from").value,
    to: $("to").value,
    category: $("category").value,
  });
  try {
    const s = await getJSON("api/stats.php?" + params);
    const csrf = (await session).csrf || "";
    $("stats").replaceChildren(
      ...[
        ["Total Sales", money(s.sales)],
        ["Transactions", s.transactions],
        ["Members", s.members],
        ["Products", s.products],
        ["Low Stock", s.lowStock.length],
      ].map(([label, value]) => {
        const box = el("div", label);
        box.append(el("strong", value));
        return box;
      })
    );
    $("low").replaceChildren(
      ...(s.lowStock.length
        ? s.lowStock.map((p) => el("li", `${p.name}: ${p.stock} left`))
        : [el("li", "All crafts have healthy stock levels.")])
    );
    draw("overTime", "line", s.overTime);
    draw("byCategory", "bar", s.byCategory);
    draw("byStatus", "doughnut", s.byStatus);

    // Render Admin Orders Table
    const ordHost = $("admin-orders");
    if (ordHost) {
      const nextMap = {
        "Pending Payment": ["Confirmed", "Cancelled", "Failed"],
        "Confirmed": ["Processing", "Cancelled"],
        "Processing": ["Completed", "Cancelled"],
        "Completed": [],
        "Cancelled": [],
        "Failed": [],
      };
      ordHost.innerHTML = `<table class="data-table"><thead><tr><th>Order</th><th>Member</th><th>Total</th><th>Status</th><th>Update Status</th></tr></thead><tbody>` +
        (s.ordersList || []).map((o) => {
          const opts = nextMap[o.status] || [];
          const ctrl = opts.length
            ? `<select data-oid="${o.order_id}">${opts.map((st) => `<option value="${esc(st)}">${esc(st)}</option>`).join("")}</select> <button type="button" class="primary" data-save-oid="${o.order_id}">Apply</button>`
            : `<span class="muted-text">Final state</span>`;
          return `<tr><td>#${o.order_id}</td><td>${esc(o.full_name)}</td><td>RM${Number(o.total_amount).toFixed(2)}</td><td><span class="badge-cat">${esc(o.status)}</span></td><td>${ctrl}</td></tr>`;
        }).join("") + `</tbody></table>`;

      ordHost.querySelectorAll("[data-save-oid]").forEach((btn) => {
        btn.onclick = async () => {
          const oid = btn.dataset.saveOid;
          const sel = ordHost.querySelector(`select[data-oid="${oid}"]`);
          const fd = new FormData();
          fd.append("csrf", csrf);
          fd.append("action", "update_order");
          fd.append("order_id", oid);
          fd.append("status", sel.value);
          const r = await fetch("api/stats.php", { method: "POST", body: fd });
          const d = await r.json();
          $("status").textContent = d.message || d.error || "";
          if (r.ok) loadStats();
        };
      });
    }

    // Render Admin Products Table
    const prodHost = $("admin-products");
    if (prodHost) {
      prodHost.innerHTML = `<table class="data-table"><thead><tr><th>Craft</th><th>Category</th><th>Price (RM)</th><th>Stock</th><th>Save</th></tr></thead><tbody>` +
        (s.productsList || []).map((p) => `<tr>
          <td>${esc(p.product_name)}</td>
          <td>${esc(p.category_name)}</td>
          <td><input type="number" step="0.01" min="0.01" max="99999.99" value="${Number(p.price).toFixed(2)}" data-price="${p.product_id}" style="width:110px"></td>
          <td><input type="number" step="1" min="0" max="9999" value="${p.stock}" data-stock="${p.product_id}" style="width:90px"></td>
          <td><button type="button" class="primary" data-save-pid="${p.product_id}">Update</button></td>
        </tr>`).join("") + `</tbody></table>`;

      prodHost.querySelectorAll("[data-save-pid]").forEach((btn) => {
        btn.onclick = async () => {
          const pid = btn.dataset.savePid;
          const price = prodHost.querySelector(`input[data-price="${pid}"]`).value;
          const stock = prodHost.querySelector(`input[data-stock="${pid}"]`).value;
          const fd = new FormData();
          fd.append("csrf", csrf);
          fd.append("action", "update_product");
          fd.append("product_id", pid);
          fd.append("price", price);
          fd.append("stock", stock);
          const r = await fetch("api/stats.php", { method: "POST", body: fd });
          const d = await r.json();
          $("status").textContent = d.message || d.error || "";
          if (r.ok) loadStats();
        };
      });
    }

    // Render Audit Log
    const audHost = $("admin-audit");
    if (audHost) {
      audHost.replaceChildren(
        ...(s.auditList || []).map((a) =>
          el("li", `[${a.created_at}] ${a.full_name} — ${a.action}: ${a.details}`)
        )
      );
    }
  } catch {
    $("status").textContent = "The dashboard could not be loaded. Please try again.";
  }
}

// ===== Session, Boutique Header & Footer =====
const esc = (s) =>
  String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
const session = fetch("api/session.php", { headers: { Accept: "application/json" } })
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

function renderChrome() {
  const here = location.pathname.split("/").pop() || "index.html";
  const hd = $("site-header");
  if (hd) {
    hd.innerHTML = `<a class="skip-link" href="#main">Skip to content</a>
<div class="stripe"></div>
<header>
  <a class="brand" href="index.html">
    <img src="logo.svg" alt="KRAF BORNEO - Sarawak Crafts Online Store" width="300" height="74">
  </a>
  <nav aria-label="Main">
    <a href="index.html"${here === "index.html" ? ' aria-current="page"' : ""}>Shop Crafts</a>
    <a href="#artisan-story">Our Artisans</a>
    <a href="cart.html"${here === "cart.html" ? ' aria-current="page"' : ""}>Cart (<span id="count">0</span>)</a>
    <a href="#footer-contact">Contact</a>
  </nav>
  <div id="account">
    <a href="login.php">Login</a>
    <a class="button" href="register.php">Register</a>
  </div>
</header>
<section class="hero" aria-label="Kraf Borneo store introduction">
  <div class="hero-inner">
    <div>
      <span class="hero-kicker">Kraf Borneo &bull; Sarawak Crafts Online Store</span>
      <p class="tag">Authentic Sarawak Crafts That Carry Living Heritage</p>
      <p>
        KRAF BORNEO is Sarawak's dedicated online craft store—bringing handwoven <strong>Pua Kumbu</strong> textiles, intricate <strong>Orang Ulu beadwork</strong>, sculpted <strong>wood carvings</strong>, and traditional <strong>pottery</strong> from local artisans directly to your home.
      </p>
      <div class="hero-cta">
        <a class="button" href="index.html#products">Explore Collection</a>
        <a class="button secondary-outline" href="#footer-contact">Custom &amp; Gift Inquiries</a>
      </div>
    </div>
    <div class="hero-showcase" aria-label="Featured Sarawak craft categories">
      <a class="showcase-tile" href="index.html?category=Pua+Kumbu#products">
        <strong>Pua Kumbu</strong>
        <span>Sacred Iban woven textiles &amp; runners</span>
      </a>
      <a class="showcase-tile" href="index.html?category=Beadwork#products">
        <strong>Borneo Beadwork</strong>
        <span>Hand-strung necklaces, cuffs &amp; charms</span>
      </a>
      <a class="showcase-tile" href="index.html?category=Wood+Carvings#products">
        <strong>Wood Carvings</strong>
        <span>Traditional shields, masks &amp; bowls</span>
      </a>
      <a class="showcase-tile" href="index.html?category=Pottery#products">
        <strong>Sarawak Pottery</strong>
        <span>Hand-shaped clay vessels &amp; keepsakes</span>
      </a>
    </div>
  </div>
</section>`;
  }

  session.then((s) => {
    const a = $("account");
    if (!a || !s.logged_in) return;
    a.innerHTML =
      (s.user.role === "admin"
        ? '<a href="admin.php">Dashboard</a>'
        : '<a href="orders.php">My Orders</a><a href="profile.php">Profile</a>') +
      `<span>Hi, <strong>${esc(String(s.user.full_name).split(" ")[0])}</strong></span><a href="logout.php">Logout</a>`;
  });

  const ft = $("site-footer");
  if (ft) {
    ft.innerHTML = `<section id="artisan-story" style="max-width:1200px;margin:0 auto;padding:0 20px;">
  <div class="story-band">
    <div>
      <span class="hero-kicker">Made in Sarawak</span>
      <h2>Handcrafted Heritage, Lasting Stories</h2>
      <p class="muted-text" style="margin:0;">
        Every piece on Kraf Borneo celebrates generations of indigenous craftsmanship across Kuching, Samarahan, Sibu, Miri, and rural longhouse communities—connecting buyers with meaningful, authentic keepsakes.
      </p>
    </div>
    <div>
      <h2>What Our Buyers Say</h2>
      <div class="reviews-grid">
        <article class="review-card">
          <div class="stars" aria-label="5 out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
          <p style="margin:0 0 6px;font-size:0.9rem;">"The Pua Kumbu weave detail and colours look even richer in person."</p>
          <small class="muted-text"><strong>Aisyah R.</strong> &bull; Kuching</small>
        </article>
        <article class="review-card">
          <div class="stars" aria-label="5 out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
          <p style="margin:0 0 6px;font-size:0.9rem;">"Ordered a beaded necklace and wooden souvenir—packed carefully and arrived fast."</p>
          <small class="muted-text"><strong>Daniel L.</strong> &bull; Kota Samarahan</small>
        </article>
      </div>
    </div>
  </div>
</section>
<footer id="footer-contact"><div class="foot">
<section><h2>Contact us</h2>
<a class="contact-card" href="mailto:hello@krafborneo.example">${svg(ICON.mail)}<span>hello@krafborneo.example</span></a>
<a class="contact-card" href="tel:+60823000000">${svg(ICON.phone)}<span>+60 82-300 000</span></a>
<a class="contact-card" href="https://maps.google.com/?q=Kuching,Sarawak" target="_blank" rel="noopener">${svg(ICON.pin)}<span>Kuching, Sarawak, Malaysia<br>Open Mon to Sat, 9am to 6pm</span></a>
<div class="icons"><a class="icon" href="https://www.facebook.com/" target="_blank" rel="noopener" aria-label="KRAFBORNEO on Facebook">${svg(ICON.fb)}</a>
<a class="icon" href="https://www.instagram.com/" target="_blank" rel="noopener" aria-label="KRAFBORNEO on Instagram">${svg(ICON.ig)}</a>
<a class="icon" href="https://wa.me/60823000000" target="_blank" rel="noopener" aria-label="Chat on WhatsApp">${svg(ICON.wa)}</a></div></section>
<section><h2>Send us an inquiry</h2>
<form class="inq" id="inq">
<label>Your name<input name="name" required minlength="2" maxlength="100" autocomplete="name"></label>
<label>Email<input type="email" name="email" required maxlength="100" autocomplete="email"></label>
<label>Message<textarea name="message" required minlength="10" maxlength="1000" rows="4"></textarea></label>
<button class="primary">Send inquiry</button></form>
<p id="inq-msg" role="status"></p></section></div>
<p class="copy">&copy; 2026 KRAF BORNEO. Sarawak Crafts Online Store. Project 2 TMN3223.</p></footer>`;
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
    location.href = "login.php?need=1&next=" + next;
    return false;
  }
  if (s.user.role !== "member") {
    const st = $("status");
    if (st) st.textContent = "Administrator accounts cannot place orders. Please use a member account.";
    return false;
  }
  return true;
}

function addToCart(p) {
  const item = cart.find((i) => i.id === p.id);
  if (!item) cart.push({ id: p.id, name: p.name, price: +p.price, stock: +p.stock, qty: 1 });
  else if (item.qty < p.stock) item.qty++;
  saveCart();
}

// ===== Payment pop-up (mock payment) =====
async function openPay() {
  if (!cart.length) return;
  if (!(await requireLogin("cart.html"))) return;
  const s = await session, u = s.user;
  $("pay")?.remove();
  const d = document.createElement("dialog");
  d.id = "pay";
  d.setAttribute("aria-labelledby", "pay-title");
  const total = cart.reduce((n, i) => n + i.price * i.qty, 0);
  d.innerHTML = `<form method="post" action="checkout.php" class="pay-grid" id="payform">
<h2 id="pay-title">Kraf Borneo Secure Checkout</h2>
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
<label>Postcode<input name="postcode" required pattern="\d{5}" maxlength="5" value="${esc(u.postcode)}"></label>
<label>City<input name="city" required minlength="2" maxlength="80" value="${esc(u.city)}"></label>
<label>State<select name="state" required>${STATES.map((x) => `<option${x === u.state ? " selected" : ""}>${esc(x)}</option>`).join("")}</select></label></fieldset>
<fieldset class="pay-grid"><legend>Payment method</legend>
<label>Method<select name="method" id="pm"><option>Online Banking</option><option>Credit Card</option><option>E-Wallet</option><option>Test: failed payment</option></select></label>
<div class="pay-grid" data-m="Online Banking"><label>Bank<select><option>Maybank2u</option><option>CIMB Clicks</option><option>Public Bank</option><option>RHB Now</option><option>Bank Islam</option></select></label></div>
<div class="pay-grid" data-m="Credit Card" hidden>
<label>Card number<input required inputmode="numeric" pattern="\d{4} ?\d{4} ?\d{4} ?\d{4}" placeholder="4111 1111 1111 1111" autocomplete="off"></label>
<label>Expiry (MM/YY)<input required pattern="(0[1-9]|1[0-2])/\d{2}" placeholder="08/28" autocomplete="off"></label>
<label>CVV<input required pattern="\d{3}" maxlength="3" inputmode="numeric" autocomplete="off"></label></div>
<div class="pay-grid" data-m="E-Wallet" hidden><label>Wallet<select><option>Touch 'n Go eWallet</option><option>GrabPay</option><option>ShopeePay</option><option>Boost</option></select></label></div>
<p data-m="Test: failed payment" hidden>This option simulates a declined payment, so you can see the order roll back.</p>
<p class="notice">Mock payment only. No money is charged. Do not enter real card details; card fields are never sent to the server.</p></fieldset>
<div class="row"><button class="primary" id="paybtn">Pay ${money(total)}</button><button type="button" id="pay-cancel" class="secondary-outline">Cancel</button></div>
</form>`;
  document.body.append(d);
  const pm = d.querySelector("#pm");
  const sync = () =>
    d.querySelectorAll("[data-m]").forEach((x) => {
      const on = x.dataset.m === pm.value;
      x.hidden = !on;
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

// ===== Start the current page =====
renderChrome();
saveCart();
const view = document.body.dataset.page;
if (view === "shop") {
  const urlCat = new URLSearchParams(location.search).get("category");
  if (urlCat && $("category")) $("category").value = urlCat;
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
  $("checkout").onclick = openPay;
  if (location.search.includes("pay=1")) openPay();
}
if (view === "admin") {
  $("filters").onchange = loadStats;
  loadStats();
}
