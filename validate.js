// validate.js: client-side checks for the field rules in Section 5 of the brief.
// Used by forms with the data-validate attribute (register, profile, admin product form).
// The SERVER checks every rule again, because browser checks can be bypassed.
(function () {
  "use strict";

  const RULES = {
    full_name: (v) => /^[\p{L} '\-.@/]{3,100}$/u.test(v.trim()) ? "" :
      "Full name must be 3–100 characters: letters, spaces and ' - . @ / only.",
    email: (v) => v.trim().length <= 100 && /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? "" :
      "Enter a valid email address (up to 100 characters).",
    phone: (v) => /^(?:0|\+60)1\d{8,9}$/.test(v.replace(/[\s-]/g, "")) ? "" :
      "Enter a Malaysian mobile number: 01 followed by 8–9 digits (e.g. 0128765432 or +60128765432).",
    delivery_address: (v) => v.trim().length >= 10 && v.trim().length <= 200 ? "" : "Address must be 10–200 characters.",
    address: (v) => v.trim().length >= 10 && v.trim().length <= 200 ? "" : "Address must be 10–200 characters.",
    postcode: (v) => /^\d{5}$/.test(v.trim()) ? "" : "Postcode must be exactly 5 digits.",
    city: (v) => v.trim().length >= 2 && v.trim().length <= 80 ? "" : "City must be 2–80 characters.",
    password: (v) => {
      if (v.length < 10 || v.length > 64) return "Password must be 10–64 characters.";
      if (!/[A-Z]/.test(v) || !/[a-z]/.test(v) || !/\d/.test(v) || !/[^A-Za-z0-9]/.test(v)) {
        return "Password needs an uppercase letter, a lowercase letter, a number and a special character.";
      }
      return "";
    },
    confirm_password: (v, form) => v !== "" && v === form.elements.password.value ? "" : "Passwords do not match.",
    product_name: (v) => v.trim().length >= 3 && v.trim().length <= 100 ? "" : "Product name must be 3–100 characters.",
    description: (v) => v.trim().length >= 20 && v.trim().length <= 1000 ? "" : "Description must be 20–1000 characters.",
    price: (v) => /^\d{1,5}(\.\d{1,2})?$/.test(v.trim()) && +v > 0 && +v <= 99999.99 ? "" :
      "Price must be above RM0 and up to RM99,999.99, with at most 2 decimal places.",
    stock: (v) => /^\d{1,4}$/.test(v.trim()) ? "" : "Stock must be a whole number from 0 to 9,999.",
    image: (v, form, input) => {
      const f = input.files && input.files[0];
      if (!f) return input.required ? "Choose a product image." : "";
      if (!["image/jpeg", "image/png", "image/webp"].includes(f.type)) return "Image must be JPG, PNG or WebP.";
      return f.size <= 2 * 1024 * 1024 ? "" : "Image must be 2 MB or smaller.";
    },
  };

  function check(input) {
    const rule = RULES[input.name];
    if (!rule) return true;
    const msg = rule(input.value || "", input.form, input);
    let box = input.parentElement.querySelector(".field-msg");
    if (!box) {
      box = document.createElement("span");
      box.className = "field-msg";
      box.setAttribute("role", "alert");
      input.insertAdjacentElement("afterend", box);
    }
    box.textContent = msg;
    input.setAttribute("aria-invalid", msg ? "true" : "false");
    return !msg;
  }

  document.querySelectorAll("form[data-validate]").forEach((form) => {
    const inputs = [...form.elements].filter((el) => RULES[el.name]);
    inputs.forEach((el) => {
      el.addEventListener("blur", () => check(el));
      el.addEventListener("input", () => {
        if (el.getAttribute("aria-invalid") === "true") check(el);
      });
    });
    form.addEventListener("submit", (e) => {
      const bad = inputs.filter((el) => !el.disabled && !check(el));
      if (bad.length) {
        e.preventDefault();
        bad[0].focus();
      }
    });
  });
})();
