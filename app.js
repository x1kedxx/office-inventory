"use strict";

const state = {
  categories: [],
  employees: [],
  suppliers: [],
  products: [],
  movements: []
};

const pageMessage = document.getElementById("pageMessage");

async function apiRequest(url, options = {}) {
  const response = await fetch(url, {
    headers: {
      "Content-Type": "application/json",
      ...(options.headers || {})
    },
    ...options
  });

  const result = await response.json().catch(() => ({}));

  if (!response.ok) {
    throw new Error(result.error || "Ошибка запроса.");
  }

  return result;
}

function showMessage(text, success = false) {
  pageMessage.textContent = text;
  pageMessage.className = success ? "message success" : "message";
}

function addOption(select, value, text) {
  const option = document.createElement("option");
  option.value = value;
  option.textContent = text;
  select.append(option);
}

function formatDate(value) {
  const date = new Date(value.replace(" ", "T"));
  return Number.isNaN(date.getTime())
    ? value
    : date.toLocaleString("ru-RU");
}

function fillSelects() {
  const categorySelect = document.getElementById("categoryId");
  const productSelect = document.getElementById("movementProduct");
  const supplierSelect = document.getElementById("supplierId");
  const employeeSelect = document.getElementById("employeeId");

  categorySelect.replaceChildren();
  productSelect.replaceChildren();
  supplierSelect.replaceChildren();
  employeeSelect.replaceChildren();

  state.categories.forEach(item =>
    addOption(categorySelect, item.id, item.name)
  );

  state.products.forEach(item =>
    addOption(productSelect, item.id, item.name)
  );

  state.suppliers.forEach(item =>
    addOption(supplierSelect, item.id, item.name)
  );

  state.employees.forEach(item =>
    addOption(employeeSelect, item.id, item.full_name)
  );
}

function renderProducts() {
  const tbody = document.getElementById("productsBody");
  const search = document.getElementById("search").value.trim().toLowerCase();

  const visibleProducts = state.products.filter(product =>
    `${product.name} ${product.category_name}`.toLowerCase().includes(search)
  );

  tbody.replaceChildren();

  if (visibleProducts.length === 0) {
    const row = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 6;
    cell.className = "empty";
    cell.textContent = "Товары не найдены.";
    row.append(cell);
    tbody.append(row);
    return;
  }

  visibleProducts.forEach(product => {
    const row = document.createElement("tr");
    const stock = Number(product.current_stock);
    const minimum = Number(product.minimum_stock);
    const isLow = stock <= minimum;

    const values = [
      product.name,
      product.category_name,
      product.unit,
      String(stock),
      String(minimum),
      isLow ? "Нужно пополнить" : "В норме"
    ];

    values.forEach((value, index) => {
      const cell = document.createElement("td");
      cell.textContent = value;

      if (index === 5) {
        cell.className = isLow ? "low" : "normal";
      }

      row.append(cell);
    });

    tbody.append(row);
  });
}

function renderMovements() {
  const tbody = document.getElementById("movementsBody");
  tbody.replaceChildren();

  if (state.movements.length === 0) {
    const row = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 6;
    cell.className = "empty";
    cell.textContent = "Операций пока нет.";
    row.append(cell);
    tbody.append(row);
    return;
  }

  state.movements.forEach(movement => {
    const row = document.createElement("tr");

    const party = movement.movement_type === "in"
      ? movement.supplier_name
      : movement.employee_name;

    const values = [
      formatDate(movement.movement_date),
      movement.movement_type === "in" ? "Поступление" : "Выдача",
      movement.product_name,
      String(movement.quantity),
      party || "—",
      movement.note || "—"
    ];

    values.forEach(value => {
      const cell = document.createElement("td");
      cell.textContent = value;
      row.append(cell);
    });

    tbody.append(row);
  });
}

function renderStats() {
  const totalStock = state.products.reduce(
    (sum, product) => sum + Number(product.current_stock),
    0
  );

  const lowCount = state.products.filter(
    product => Number(product.current_stock) <= Number(product.minimum_stock)
  ).length;

  document.getElementById("productCount").textContent =
    String(state.products.length);
  document.getElementById("totalStock").textContent =
    String(totalStock);
  document.getElementById("lowCount").textContent =
    String(lowCount);
}

function render() {
  fillSelects();
  renderProducts();
  renderMovements();
  renderStats();
}

async function loadData() {
  try {
    const result = await apiRequest("api.php?action=init");

    state.categories = result.categories || [];
    state.employees = result.employees || [];
    state.suppliers = result.suppliers || [];
    state.products = result.products || [];
    state.movements = result.movements || [];

    render();

    if (state.products.length === 0) {
      showMessage("Добавьте первый товар, чтобы начать работу.");
    } else {
      showMessage("");
    }
  } catch (error) {
    showMessage(error.message);
  }
}

document.getElementById("movementType").addEventListener("change", event => {
  const isIncoming = event.target.value === "in";

  document.getElementById("supplierBlock").hidden = !isIncoming;
  document.getElementById("employeeBlock").hidden = isIncoming;
});

document.getElementById("productForm").addEventListener("submit", async event => {
  event.preventDefault();

  const payload = {
    action: "create_product",
    name: document.getElementById("productName").value.trim(),
    category_id: Number(document.getElementById("categoryId").value),
    unit: document.getElementById("unit").value.trim(),
    minimum_stock: Number(document.getElementById("minimumStock").value)
  };

  try {
    const result = await apiRequest("api.php", {
      method: "POST",
      body: JSON.stringify(payload)
    });

    event.target.reset();
    document.getElementById("minimumStock").value = "5";

    await loadData();
    showMessage(result.message, true);
  } catch (error) {
    showMessage(error.message);
  }
});

document.getElementById("movementForm").addEventListener("submit", async event => {
  event.preventDefault();

  const type = document.getElementById("movementType").value;

  const payload = {
    action: "create_movement",
    movement_type: type,
    product_id: Number(document.getElementById("movementProduct").value),
    quantity: Number(document.getElementById("quantity").value),
    note: document.getElementById("note").value.trim()
  };

  if (type === "in") {
    payload.supplier_id = Number(document.getElementById("supplierId").value);
  } else {
    payload.employee_id = Number(document.getElementById("employeeId").value);
  }

  try {
    const result = await apiRequest("api.php", {
      method: "POST",
      body: JSON.stringify(payload)
    });

    event.target.reset();
    document.getElementById("movementType").value = "in";
    document.getElementById("supplierBlock").hidden = false;
    document.getElementById("employeeBlock").hidden = true;

    await loadData();
    showMessage(result.message, true);
  } catch (error) {
    showMessage(error.message);
  }
});

document.getElementById("search").addEventListener("input", renderProducts);

loadData();