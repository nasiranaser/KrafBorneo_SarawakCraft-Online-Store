// true = sample data (GitHub Pages / static preview).
// Set to false once deployed to your PHP + MySQL server.
const DEMO = true;

// ===== Helpers =====
const $ = (id) => document.getElementById(id);
const money = (n) => "RM" + Number(n).toFixed(2);
const el = (tag, text = "", cls = "") =>
  Object.assign(document.createElement(tag), { textContent: text, className: cls });

const IMAGE_MAP = {
  "Pua Kumbu Table Runner": "pua-kumbu-runner.jpg",
  "Pua Kumbu Wall Hanging": "pua-kumbu-wall.jpg",
  "Pua Kumbu Cushion Cover": "pua-kumbu-cushion.jpg",
  "Pua Kumbu Small Textile": "pua-kumbu-small.jpg",
  "Pua Kumbu Gift Set": "pua-kumbu-gift.jpg",
  "Traditional Beaded Necklace": "bead-necklace.jpg",
  "Beaded Bracelet": "bead-bracelet.jpg",
  "Beaded Earrings": "bead-earrings.jpg",
  "Beaded Keychain": "bead-keychain.jpg",
  "Beaded Bag Decoration": "bead-bag-decoration.jpg",
  "Wooden Tribal Mask": "wooden-mask.jpg",
  "Hand-carved Wooden Bowl": "wooden-bowl.jpg",
  "Wooden Orangutan Figure": "wooden-orangutan.jpg",
  "Traditional Wooden Shield": "wooden-shield.jpg",
  "Wooden Key Holder": "wooden-key-holder.jpg",
  "Handmade Pottery Vase": "pottery-vase.jpg",
  "Traditional Clay Pot": "clay-pot.jpg",
  "Ceramic Souvenir Cup": "ceramic-cup.jpg",
  "Decorative Pottery Bowl": "pottery-bowl.jpg",
  "Mini Pottery Set": "mini-pottery-set.jpg",
};

// ===== Sample products (20 Sarawak crafts across 4 categories) =====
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
    list
      .split(",")
      .map((s) => s.trim())
      .filter(Boolean)
      .map((s) => {
        const [rawName, price, stock] = s.split(":");
        const name = (prefix + rawName).trim();
        return {
          name,
          category,
          price: +price,
          stock: +stock,
          image: IMAGE_MAP[name],
        };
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
  const slug = p.name
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "");
  const file = (p.image || IMAGE_MAP[p.name] || `${slug}.jpg`).replace(/^images\//, "");
  img.alt = p.name;
  img.loading = "lazy";
  img.onerror = () => photo.replaceChildren("Product photo");
  img.src = "images/" + file;
  photo.append(img);
  const button = el("button", p.stock > 0 ? "Add to cart" : "Out of stock", "primary");
  button.disabled = p.stock < 1;
  const buy = el("button", "Buy now");
  buy.disabled = p.stock < 1;
  button.onclick = async () => {
    if (!(await requireLogin("index.html"))) return;
    addToCart(p);
    if ($("status")) $("status").textContent = p.name + " is in your cart.";
  };
  buy.onclick = async () => {
    if (!(await requireLogin("cart.html"))) return;
    addToCart(p);
    location.href = "cart.html?pay=1";
  };
  const actions = el("div", "", "actions");
  actions.append(button, buy);
  card.append(photo, el("h3", p.name), el("p", p.category), el("strong", money(p.price)), actions);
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
  if (!cart.length) {
    cartEl.textContent = "Your cart is empty. Add something from the shop.";
  }
  totalEl.textContent = money(cart.reduce((n, i) => n + i.price * i.qty, 0));
}

// ===== Admin dashboard =====
const charts = {};
function draw(id, type, obj) {
  if (!window.Chart || !$(id)) return;
  charts[id]?.destroy();
  charts[id] = new Chart($(id), {
    type,
    data: {
      labels: Object.keys(obj || {}),
      datasets: [
        {
          label: id === "byStatus" ? "Orders" : "Sales (RM)",
          data: Object.values(obj || {}),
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
  const fromVal = $("from")?.value || "";
  const toVal = $("to")?.value || "";
  const catVal = $("category")?.value || "";
  const orders = Array.from({ length: 36 }, (_, i) => ({
    date: `2026-${String(7 + (i % 6)).padStart(2, "0")}-10`,
    p: SAMPLE[(i * 7) % SAMPLE.length],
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
  const products = SAMPLE.filter((p) => !catVal || p.category === catVal);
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
    from: $("from")?.value || "",
    to: $("to")?.value || "",
    category: $("category")?.value || "",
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
    draw("overTime", "line", s.overTime);
    draw("byCategory", "bar", s.byCategory);
    draw("byStatus", "doughnut", s.byStatus);
  } catch {
    if ($("status")) {
      
