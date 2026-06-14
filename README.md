# Prestige Motors

Prestige Motors is a PHP and MySQL luxury vehicle marketplace developed as a university project combining Web Development and System Security concepts.

The platform allows customers to browse luxury vehicles, manage wishlists and carts, place orders, generate invoices, and securely store order information using conventional cryptographic tools.

---

## Features

### Customer Features

* Luxury vehicle catalog
* Vehicle category browsing
* User registration and login
* Shopping cart management
* Wishlist functionality
* Secure checkout process
* Promo code support
* Order history
* Order details page
* Invoice generation
* English and Italian language support

### Admin Features

* Vehicle management
* User management
* Order management
* Cart monitoring
* Inventory management
* Revenue and sales monitoring

### Security Features

* JWT session validation
* HMAC-SHA256 digital signatures
* AES-256-CBC encryption
* Order integrity verification
* Fake data prevention
* Tampering detection
* Server-side validation

---

## Technologies

* PHP 8
* MySQL
* PDO Prepared Statements
* HTML5
* CSS3
* JavaScript
* JWT
* HMAC-SHA256
* AES-256-CBC
* XAMPP

---

## Project Structure

```text
ecommerce/
│
├── admin/
│   ├── includes/
│   │   ├── header.php
│   │   └── footer.php
│   │
│   ├── carts.php
│   ├── dashboard.php
│   ├── order_details.php
│   ├── orders.php
│   ├── product_create.php
│   ├── product_delete.php
│   ├── product_edit.php
│   ├── products.php
│   └── users.php
│
├── config/
│   ├── auth.php
│   ├── db.php
│   ├── lang.php
│   └── security.php
│
├── database/
│   └── migrations/
│       ├── 001_create_cart_items.sql
│       └── 002_security_columns.sql
│
├── docs/
│   └── security_report.md
│
├── includes/
│   ├── header.php
│   ├── footer.php
│   └── product_card.php
│
├── public/
│   ├── assets/
│   │   ├── admin.css
│   │   ├── components.css
│   │   ├── layout.css
│   │   ├── style.css
│   │   └── hero.jpg
│   │
│   ├── cart_add.php
│   ├── cart_update.php
│   ├── cart.php
│   ├── checkout.php
│   ├── index.php
│   ├── invoice.php
│   ├── login.php
│   ├── logout.php
│   ├── order_details.php
│   ├── order_place.php
│   ├── order_success.php
│   ├── orders.php
│   ├── register.php
│   ├── test.php
│   ├── wishlist_toggle.php
│   └── wishlist.php
│
├── database.sqlite
├── debug_orders.php
├── describe_orders.php
└── README.md
```

---

## Database Tables

Main tables used by the application:

* users
* products
* orders
* order_items
* cart_items
* wishlist

Security-enhanced columns inside orders:

* signature
* shipping_address_encrypted
* shipping_iv

---

## Security Implementation

### JWT Authentication

Users receive a JSON Web Token after login.

Protected pages validate:

* token signature
* token expiration
* user identity
* role consistency

---

### Digital Signatures (HMAC-SHA256)

Every order is digitally signed using HMAC-SHA256.

The signature protects:

* Order ID
* User ID
* Total Amount
* Creation Timestamp

When the order or invoice page is opened, the signature is verified again.

Any database modification causes verification failure.

---

### AES-256-CBC Encryption

Sensitive shipping information is encrypted before being stored in the database.

Stored values:

* Encrypted shipping address
* Initialization Vector (IV)

This prevents direct disclosure of personal information even if database records are exposed.

---

### Fake Data Prevention

The project implements fake data prevention using conventional cryptographic tools:

* JWT validation
* HMAC order signatures
* AES encrypted data storage
* Server-side validation
* Integrity verification

If order information is modified directly in the database, the system detects tampering and warns the user.

---

## How to Run

1. Start Apache and MySQL using XAMPP.

2. Place the project in:

```text
C:/xampp/htdocs/ecommerce
```

3. Create the database:

```text
ecommerce_db
```

4. Import all required tables.

5. Run migrations:

```text
database/migrations/001_create_cart_items.sql
database/migrations/002_security_columns.sql
```

6. Open the application:

```text
http://localhost/ecommerce/public/index.php
```

7. Open the admin dashboard:

```text
http://localhost/ecommerce/admin/dashboard.php
```

---

## Security Demonstration

1. Login to the system.
2. Place an order.
3. Open Order Details.
4. Verify the message:

```text
Order integrity verified — digital signature valid
```

5. Open Invoice.
6. Verify the message:

```text
Invoice integrity verified — digital signature valid
```

7. Modify the order total directly in phpMyAdmin.
8. Refresh the order page.
9. The system detects tampering and displays a warning.

---

## Languages

Supported languages:

* English
* Italian

Translations are stored in:

```text
config/lang.php
```