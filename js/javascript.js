let order = {};
let total = 0;

function addItem(name, price) {
    const qtyInput = document.getElementById(`qty-${name}`);
    let quantity = parseInt(qtyInput.value);
    if (isNaN(quantity) || quantity <= 0) {
        alert("Please enter a valid quantity.");
        return;
    }

    if (order[name]) {
        order[name].quantity += quantity;
    } else {
        order[name] = { price: price, quantity: quantity };
    }

    updateOrder();
}

function updateOrder() {
    const orderList = document.getElementById('order-list');
    const totalDisplay = document.getElementById('total');
    orderList.innerHTML = '';
    total = 0;

    for (let item in order) {
        const { price, quantity } = order[item];
        total += price * quantity;

        const itemDiv = document.createElement('div');
        itemDiv.classList.add('ordered-item');
        itemDiv.innerText = `${item} - Qty: ${quantity}`;
        orderList.appendChild(itemDiv);
    }

    totalDisplay.innerText = `₱${total}`;
}

function payOrder() {
    const cashInput = document.getElementById('cash');
    let cash = parseFloat(cashInput.value);
    if (isNaN(cash) || cash < total) {
        alert("Not enough balance. Please try again.");
        return;
    }

    let change = cash - total;
    alert(`Payment successful!\nChange: ₱${change.toFixed(2)}`);

    // Reset
    order = {};
    total = 0;
    document.getElementById('order-list').innerHTML = '';
    document.getElementById('total').innerText = '₱0';
    document.getElementById('cash').value = '';
    document.querySelectorAll(".qty-input").forEach(input => input.value = '');
}
