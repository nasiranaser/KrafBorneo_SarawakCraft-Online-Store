// true = sample data. Set to false once your PHP endpoints are ready.
const DEMO = true;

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

// ===== API requests =====
async function getJSON(url, signal) {
  const res = await fetch(url, { signal, headers: { Accept: "application/json" } });
  if (!res.ok) throw new Error("Request failed: " + res.status);
  return res.json();
}

// ===== Cart storage =====
// The cart keeps a copy for display only. The server must recheck price and stock.
let cart = [];
try {
  cart = JSON.parse(localStorage.getItem("cart")) || [];
} catch {}
function saveCart() {
  try {
    localStorage.setItem("cart", JSON.stringify(cart));
  } catch {}
  $("count").textContent = cart.reduce((n, i) => n + i.qty, 0);
}

// ===== Shop page: search, filters and pagination =====
let page = 1,
  controller;
function sampleProducts() {
  const [min, max] = ($("price").value || "0-99999.99").split("-").map(Number);
  const q = $("q").value.trim().toLowerCase();
  const all = SAMPLE.filter(
    (p) =>
      p.name.toLowerCase().includes(q) &&
      (!$("category").value || p.category === $("category").value) &&
      p.price >= min &&
      p.price <= max,
  ).sort((a, b) => ($("sort").value === "asc" ? a.price - b.price : b.price - a.price));
  return {
    items: all.slice((page - 1) * 8, page * 8),
    pages: Math.max(1, Math.ceil(all.length / 8)),
  };
}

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
    const data = DEMO
      ? sampleProducts()
      : await getJSON("api/products.php?" + params, controller.signal);
    $("status").textContent = data.items.length
      ? ""
      : "No products match. Try another search or filter.";
    $("products").replaceChildren(...data.items.map(productCard));
    $("pageinfo").textContent = `Page ${page} of ${data.pages}`;
    $("prev").disabled = page <= 1;
    $("next").disabled = page >= data.pages;
  } catch (e) {
    if (e.name !== "AbortError")
      $("status").textContent = "Products could not be loaded. Please try again.";
  }
}

function productCard(p) {
  const card = el("article", "", "card"),
    photo = el("div", "", "photo"),
    img = el("img");
  img.alt = p.name;
  img.onerror = () => photo.replaceChildren("Product photo");
  img.src = "images/" + (p.image || p.name.toLowerCase().replaceAll(" ", "-") + ".jpg");
  photo.append(img);
  const button = el("button", p.stock > 0 ? "Add to cart" : "Out of stock", "primary");
  button.disabled = p.stock < 1;
  button.onclick = () => {
    const item = cart.find((i) => i.id === p.id);
    if (!item)
      cart.push({ id: p.id, name: p.name, price: +p.price, stock: +p.stock, qty: 1 });
    else if (item.qty < p.stock) item.qty++;
    saveCart();
    $("status").textContent = p.name + " is in your cart.";
  };
  card.append(
    photo,
    el("h3", p.name),
    el("p", p.category),
    el("strong", money(p.price)),
    button,
  );
  return card;
}

// ===== Cart page =====
function showCart() {
  $("cart").replaceChildren(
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
    }),
  );
  if (!cart.length)
    $("cart").textContent = "Your cart is empty. Add something from the shop.";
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

// Made-up sales records, used only in demo mode.
function sampleStats() {
  const statuses = [
    "Completed",
    "Processing",
    "Confirmed",
    "Pending Payment",
    "Cancelled",
  ];
  const orders = Array.from({ length: 36 }, (_, i) => ({
    date: `2026-${String(7 + (i % 6)).padStart(2, "0")}-10`,
    p: SAMPLE[(i * 7) % 20],
    status: statuses[(i * 3) % 5],
  })).filter(
    (o) =>
      (!$("from").value || o.date >= $("from").value) &&
      (!$("to").value || o.date <= $("to").value) &&
      (!$("category").value || o.p.category === $("category").value),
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
    (p) => !$("category").value || p.category === $("category").value,
  );
  s.products = products.length;
  s.lowStock = products.filter((p) => p.stock <= 8);
  for (const o of orders.sort((a, b) => a.date.localeCompare(b.date))) {
    s.byStatus[o.status] = (s.byStatus[o.status] || 0) + 1;
    if (o.status !== "Completed") continue;
    s.sales += o.p.price;
    s.overTime[o.date.slice(0, 7)] = (s.overTime[o.date.slice(0, 7)] || 0) + o.p.price;
    s.byCategory[o.p.category] = (s.byCategory[o.p.category] || 0) + o.p.price;
  }
  return s;
}

async function loadStats() {
  const params = new URLSearchParams({
    from: $("from").value,
    to: $("to").value,
    category: $("category").value,
  });
  try {
    const s = DEMO ? sampleStats() : await getJSON("api/stats.php?" + params);
    $("status").textContent = DEMO ? "Sample data for demonstration." : "";
    $("stats").replaceChildren(
      ...[
        ["Total sales", money(s.sales)],
        ["Transactions", s.transactions],
        ["Members", s.members],
        ["Products", s.products],
        ["Low stock", s.lowStock.length],
      ].map(([label, value]) => {
        const box = el("div", label);
        box.append(el("strong", value));
        return box;
      }),
    );
    $("low").replaceChildren(
      ...s.lowStock.map((p) => el("li", `${p.name}: ${p.stock} left`)),
    );
    draw("overTime", "line", s.overTime);
    draw("byCategory", "bar", s.byCategory);
    draw("byStatus", "doughnut", s.byStatus);
  } catch {
    $("status").textContent = "The dashboard could not be loaded. Please try again.";
  }
}

// ===== Start the current page =====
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
if (view === "cart") showCart();
if (view === "admin") {
  $("filters").onchange = loadStats;
  loadStats();
}