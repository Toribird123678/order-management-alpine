<?php
// pos_menu.php - Combined POS system and customer menu
require_once 'config.php';

$pdo = getDBConnection();
$message = '';
$error = '';

// Check if user is logged in to determine interface mode
$isLoggedIn = isLoggedIn();
$isAdmin = $isLoggedIn && (isAdmin() || isSuperAdmin());

// Handle order submission (for logged-in users)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'process_order') {
    if (!$isAdmin) {
        $error = 'Only authorized staff can process orders';
    } else {
        $order_items = json_decode($_POST['order_items'], true);
        
        if (empty($order_items)) {
            $error = 'No items in the order';
        } else {
            try {
                $pdo->beginTransaction();
                
                // Generate order number
                $order_number = generateOrderNumber();
                
                // Calculate total
                $total_amount = 0;
                foreach ($order_items as $item) {
                    $total_amount += $item['subtotal'];
                }
                
                // Insert order
                $stmt = $pdo->prepare("INSERT INTO orders (order_number, total_amount, cashier_id) VALUES (?, ?, ?)");
                $stmt->execute([$order_number, $total_amount, $_SESSION['user_id']]);
                $order_id = $pdo->lastInsertId();
                
                // Insert order items (only for real products, skip demo products)
                $stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
                foreach ($order_items as $item) {
                    // Skip demo products (they have string IDs starting with 'demo')
                    if (!is_numeric($item['product_id']) && strpos($item['product_id'], 'demo') === 0) {
                        continue;
                    }
                    $stmt->execute([$order_id, $item['product_id'], $item['quantity'], $item['unit_price'], $item['subtotal']]);
                }
                
                $pdo->commit();
                $message = "Order #{$order_number} processed successfully! Total: " . formatCurrency($total_amount);
                
            } catch(PDOException $e) {
                $pdo->rollBack();
                $error = 'Database error: ' . $e->getMessage();
            }
        }
    }
}

// Get all products
try {
    $stmt = $pdo->query("SELECT * FROM products ORDER BY name");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // If no products exist, show default products for demonstration
    if (empty($products)) {
        $products = [
            [
                'id' => 'demo1',
                'name' => 'Sea Salt Coffee',
                'price' => 150.00,
                'image_path' => 'uploads/sea_salt_coffee.webp'
            ],
            [
                'id' => 'demo2',
                'name' => 'Caramel Macchiato Frappe',
                'price' => 180.00,
                'image_path' => 'uploads/caramel-macchiato-frappe.5b66efaa.jpg'
            ],
            [
                'id' => 'demo3',
                'name' => 'Signature Brew',
                'price' => 120.00,
                'image_path' => 'uploads/sea_salt_coffee.webp'
            ]
        ];
        $showDemoMessage = true;
    } else {
        $showDemoMessage = false;
    }
} catch(PDOException $e) {
    // Fallback to demo products if database error
        $products = [
        [
            'id' => 'demo1',
            'name' => 'Sea Salt Coffee',
            'price' => 150.00,
            'image_path' => 'uploads/sea_salt_coffee.webp'
        ],
        [
            'id' => 'demo2',
            'name' => 'Caramel Macchiato Frappe',
            'price' => 180.00,
            'image_path' => 'uploads/caramel-macchiato-frappe.5b66efaa.jpg'
        ],
        [
            'id' => 'demo3',
            'name' => 'Signature Brew',
            'price' => 120.00,
            'image_path' => 'uploads/sea_salt_coffee.webp'
        ]
    ];
    $showDemoMessage = true;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isAdmin ? 'POS System' : 'Menu'; ?> - Cavite Brew</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display&family=Open+Sans&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        body {
            padding: 20px;
            <?php if ($isAdmin): ?>
            background-color: #f8f9fa;
            <?php endif; ?>
        }
        .menu-item {
            border: 1px solid #ccc;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            margin-bottom: 15px;
            <?php if ($isAdmin): ?>
            cursor: pointer;
            transition: transform 0.2s;
            <?php endif; ?>
        }
        <?php if ($isAdmin): ?>
        .menu-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        <?php endif; ?>
        .menu-item img {
            width: 200px;
            height: 200px;
            object-fit: cover;
            border-radius: 8px;
            margin-bottom: 15px;
        }
        .order-summary {
            border: 1px solid #ccc;
            border-radius: 10px;
            padding: 15px;
            height: 100%;
        }
        .order-summary h4 {
            margin-bottom: 20px;
        }
        .cart-item {
            border-bottom: 1px solid #dee2e6;
            padding: 10px 0;
        }
        .cart-item:last-child {
            border-bottom: none;
        }
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .quantity-btn {
            width: 30px;
            height: 30px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .navbar {
            margin-bottom: 20px;
        }
        .mode-indicator {
            position: fixed;
            top: 10px;
            right: 10px;
            z-index: 1000;
        }
        .product-card {
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            border: 2px solid transparent;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            border-color: #6a8d73;
        }
        .cart-item {
            border-bottom: 1px solid #dee2e6;
            padding: 10px 0;
        }
        .cart-item:last-child {
            border-bottom: none;
        }
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .quantity-btn {
            width: 30px;
            height: 30px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="<?php echo $isAdmin ? 'index.php' : 'index.php'; ?>">
                <i class="fas fa-cash-register me-2"></i>Cavite Brew
            </a>
            <div class="navbar-nav ms-auto">
                <?php if ($isLoggedIn): ?>
                    <span class="navbar-text me-3">
                        Welcome, <?php echo $_SESSION['username']; ?> 
                        <span class="badge bg-light text-dark"><?php echo ucfirst(str_replace('_', ' ', $_SESSION['role'])); ?></span>
                    </span>
                    <a class="btn btn-outline-light me-2" href="index.php">
                        <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                    </a>
                    <?php if ($isAdmin): ?>
                    <a class="btn btn-outline-light me-2" href="products.php">
                        <i class="fas fa-box me-1"></i>Products
                    </a>
                    <a class="btn btn-outline-light me-2" href="reports.php">
                        <i class="fas fa-chart-bar me-1"></i>Reports
                    </a>
                    <?php endif; ?>
                    <?php if (isSuperAdmin()): ?>
                    <a class="btn btn-outline-light me-2" href="users.php">
                        <i class="fas fa-users me-1"></i>Users
                    </a>
                    <?php endif; ?>
                    <a class="btn btn-outline-light" href="logout.php">Logout</a>
                <?php else: ?>
                    <a class="btn btn-outline-light me-2" href="login.php">Login</a>
                    <a class="btn btn-outline-light" href="register.php">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Mode Indicator -->
    <?php if ($isAdmin): ?>
    <div class="mode-indicator">
        <span class="badge bg-success fs-6">
            <i class="fas fa-user-shield me-1"></i>Staff Mode
        </span>
    </div>
    <?php endif; ?>

    <div class="container">
        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($showDemoMessage) && $showDemoMessage && $isAdmin): ?>
            <div class="alert alert-info alert-dismissible fade show">
                <i class="fas fa-info-circle me-2"></i>
                <strong>Demo Products:</strong> No products have been added to the system yet. These are sample products for demonstration. 
                <a href="products.php" class="alert-link">Add your own products</a> to replace these demo items.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row" x-data="posSystem()" x-init="init()">
            <!-- Menu Section -->
            <div class="<?php echo $isAdmin ? 'col-md-8' : 'col-12'; ?>">
                <h2><?php echo $isAdmin ? 'POS System - Products' : 'Our Menu'; ?></h2>
                <div class="row">
                    <template x-for="item in menu" :key="item.id">
                        <div class="col-md-4 mb-3">
                            <?php if ($isAdmin): ?>
                            <!-- Admin POS interface -->
                            <div class="card product-card h-100" @click="addToCart(item)">
                                <div class="card-body text-center p-3">
                                    <img :src="item.image_path" :alt="item.name" 
                                         class="img-fluid mb-3" style="height: 150px; object-fit: cover; border-radius: 8px;">
                                    <h6 class="card-title mb-2" x-text="item.name"></h6>
                                    <p class="card-text text-primary fw-bold mb-0" x-text="'₱' + parseFloat(item.price).toFixed(2)"></p>
                                </div>
                            </div>
                            <?php else: ?>
                            <!-- Customer menu interface -->
                            <div class="card h-100">
                                <div class="card-body text-center p-3">
                                    <img :src="item.image_path" :alt="item.name" 
                                         class="img-fluid mb-3" style="height: 150px; object-fit: cover; border-radius: 8px;">
                                    <h6 class="card-title mb-2" x-text="item.name"></h6>
                                    <p class="card-text text-primary fw-bold mb-3" x-text="'₱' + parseFloat(item.price).toFixed(2)"></p>
                                    <input type="number" class="form-control mb-2" :id="'qty-' + item.name" min="1" value="1">
                                    <button class="btn btn-primary w-100" @click="addToOrder(item)">
                                        Add to order
                                    </button>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </template>
                </div>
            </div>

            <?php if ($isAdmin): ?>
            <!-- Order Cart Section (Admin Only) -->
            <div class="col-md-4">
                <div class="order-summary">
                    <h4><i class="fas fa-shopping-cart me-2"></i>Order Cart</h4>
                    <div id="cart-items">
                        <template x-if="cart.length === 0">
                            <div class="text-center text-muted">
                                <i class="fas fa-shopping-cart fa-2x mb-2"></i>
                                <p>No items in cart</p>
                            </div>
                        </template>
                        
                        <template x-for="(item, index) in cart" :key="index">
                            <div class="cart-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="mb-1" x-text="item.name"></h6>
                                        <small class="text-muted" x-text="'₱' + item.unit_price.toFixed(2) + ' each'"></small>
                                    </div>
                                    <div class="quantity-controls">
                                        <button class="btn btn-sm btn-outline-secondary quantity-btn" @click="updateQuantity(index, -1)">
                                            <i class="fas fa-minus"></i>
                                        </button>
                                        <span class="mx-2" x-text="item.quantity"></span>
                                        <button class="btn btn-sm btn-outline-secondary quantity-btn" @click="updateQuantity(index, 1)">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger ms-2" @click="removeFromCart(index)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <strong x-text="'₱' + item.subtotal.toFixed(2)"></strong>
                                </div>
                            </div>
                        </template>
                    </div>
                    
                    <div class="mt-3" x-show="cart.length > 0">
                        <hr>
                        <div class="d-flex justify-content-between mb-3">
                            <strong>Total:</strong>
                            <strong x-text="'₱' + cartTotal.toFixed(2)"></strong>
                        </div>
                        
                        <div class="mb-3">
                            <label for="cash-input" class="form-label">
                                <i class="fas fa-money-bill me-2"></i>Enter Amount Here
                            </label>
                            <input type="number" class="form-control" id="cash-input" x-model="cashAmount" placeholder="Enter cash amount..." step="0.01" min="0">
                        </div>
                        
                        <div x-show="paymentMessage" 
                             :class="'alert alert-' + (paymentMessageType === 'success' ? 'success' : 'danger')"
                             x-text="paymentMessage">
                        </div>
                        
                        <button type="button" class="btn btn-success w-100 mb-2" @click="processPayment()">
                            <i class="fas fa-credit-card me-2"></i>Pay Order
                        </button>
                        
                        <form method="POST" id="order-form" style="display: none;">
                            <input type="hidden" name="action" value="process_order">
                            <input type="hidden" name="order_items" :value="JSON.stringify(cart)">
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function posSystem() {
            return {
                menu: <?php echo json_encode($products); ?>,
                cart: [],
                cashAmount: '',
                paymentMessage: '',
                paymentMessageType: '',
                orders: {},
                
                get cartTotal() {
                    return this.cart.reduce((sum, item) => sum + item.subtotal, 0);
                },
                
                init() {
                    // Initialize if needed
                },
                
                <?php if ($isAdmin): ?>
                addToCart(product) {
                    const existingItem = this.cart.find(item => item.product_id === product.id);
                    
                    if (existingItem) {
                        existingItem.quantity += 1;
                        existingItem.subtotal = existingItem.quantity * existingItem.unit_price;
                    } else {
                        this.cart.push({
                            product_id: product.id,
                            name: product.name,
                            unit_price: parseFloat(product.price),
                            quantity: 1,
                            subtotal: parseFloat(product.price)
                        });
                    }
                },
                
                updateQuantity(index, change) {
                    this.cart[index].quantity += change;
                    
                    if (this.cart[index].quantity <= 0) {
                        this.cart.splice(index, 1);
                    } else {
                        this.cart[index].subtotal = this.cart[index].quantity * this.cart[index].unit_price;
                    }
                },
                
                removeFromCart(index) {
                    this.cart.splice(index, 1);
                },
                
                processPayment() {
                    const cash = parseFloat(this.cashAmount);
                    const total = this.cartTotal;
                    
                    if (isNaN(cash) || cash <= 0) {
                        this.showPaymentMessage('Please enter a valid amount', 'danger');
                        return;
                    }
                    
                    if (cash < total) {
                        this.showPaymentMessage('Not enough balance. Please try again', 'danger');
                        return;
                    }
                    
                    const change = cash - total;
                    this.showPaymentMessage(`Thanks for ordering! Here's your ₱${change.toFixed(2)} change`, 'success');
                    
                    // Submit the order after successful payment
                    setTimeout(() => {
                        document.getElementById('order-form').submit();
                    }, 2000);
                },
                
                showPaymentMessage(message, type) {
                    this.paymentMessage = message;
                    this.paymentMessageType = type;
                    
                    // Auto-hide after 5 seconds
                    setTimeout(() => {
                        this.paymentMessage = '';
                    }, 5000);
                }
                <?php else: ?>
                addToOrder(item) {
                    const qtyInput = document.getElementById(`qty-${item.name}`);
                    const qty = parseInt(qtyInput.value) || 1;
                    
                    if (!this.orders[item.name]) {
                        this.orders[item.name] = { price: parseFloat(item.price), qty: qty };
                    } else {
                        this.orders[item.name].qty += qty;
                    }
                    
                    // Reset quantity input
                    qtyInput.value = 1;
                }
                <?php endif; ?>
            }
        }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
