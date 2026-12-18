# UML & Architecture Diagrams
**Project:** Mama's Jewelry Shop Management System (JSMS)

## 1. Use Case Diagram
```mermaid
flowchart LR
  Manager(["Shop Manager / Owner"])
  Sales(["Sales Attendant"])
  Goldsmith(["Goldsmith / Jeweler"])
  Inventory(["Inventory Manager"])
  Customer(["Customer"])

  subgraph JSMS["Mama's Jewelry Shop Management System"]
    UC1["Manage Users & Audit Logs"]
    UC2["View Executive Reports & Export"]
    UC3["Register Customers"]
    UC4["Process POS Sale & Paystack"]
    UC5["Manage Custom Orders & Materials"]
    UC6["Manage Inventory & Certifications"]
    UC7["Manage Suppliers & Purchase Orders"]
    UC8["Process Insurance Claims"]
    UC9["Track Own Orders, Receipts & Claims"]
  end

  Manager --> UC1
  Manager --> UC2
  Manager --> UC8
  Sales --> UC3
  Sales --> UC4
  Goldsmith --> UC5
  Inventory --> UC6
  Inventory --> UC7
  Customer --> UC9
  Customer --> UC5
  Customer --> UC8
```

## 2. Class Diagram (Core Domain Model)
```mermaid
classDiagram
  class User {
    +int id
    +string username
    +string email
    +string password_hash
    +attemptLogin()
    +can(permission)
  }
  class Role {
    +int id
    +string name
    +string slug
  }
  class Customer {
    +int id
    +string customer_code
    +string full_name
    +string phone
  }
  class Product {
    +int id
    +string product_code
    +string karat
    +decimal price
    +int quantity
  }
  class Sale {
    +int id
    +string receipt_number
    +decimal total_amount
    +string payment_status
  }
  class Payment {
    +int id
    +string transaction_ref
    +string payment_method
    +string status
    +bool verified_on_server
  }
  class CustomOrder {
    +int id
    +string order_code
    +string status
    +bool design_verified
  }
  class InsuranceClaim {
    +int id
    +string claim_code
    +decimal claim_amount
    +string status
  }

  Role "1" --> "*" User
  User "1" --> "0..1" Customer
  Customer "1" --> "*" Sale
  Sale "1" --> "*" Payment
  Customer "1" --> "*" CustomOrder
  Customer "1" --> "*" InsuranceClaim
```

## 3. Activity Diagram (POS & Paystack Checkout)
```mermaid
flowchart TD
  Start([Start POS Sale]) --> SelectCust[Select Customer & Add Products]
  SelectCust --> CheckStock{Stock Sufficient?}
  CheckStock -- No --> ErrStock[Show Stock Error] --> SelectCust
  CheckStock -- Yes --> ChooseMethod{Payment Method?}
  ChooseMethod -- Counter Cash/Card/MoMo --> Deduct[Deduct Stock & Record Movement]
  Deduct --> Receipt[Generate Printable Receipt] --> End([End])
  ChooseMethod -- Paystack Sandbox --> InitPay[Initialize Paystack & Create Pending Sale]
  InitPay --> Checkout[Customer Authorizes on Sandbox]
  Checkout --> Verify{Server Verification OK?}
  Verify -- Yes --> Deduct
  Verify -- No --> FailSale[Mark Sale Failed & Keep Stock] --> End
```

## 4. Sequence Diagram (Paystack Payment Verification)
```mermaid
sequenceDiagram
  actor Attendant
  participant POS as pos.php
  participant Service as paystack_service.php
  participant Sandbox as Paystack / Sandbox
  participant Callback as callback.php
  participant DB as MySQL (PDO)

  Attendant->>POS: Submit Cart (Paystack)
  POS->>DB: Insert Pending Sale & Payment
  POS->>Service: initializePaystackTransaction()
  Service-->>POS: authorization_url
  POS-->>Attendant: Redirect to Checkout
  Attendant->>Sandbox: Authorize Test Payment
  Sandbox-->>Callback: Redirect with reference & sig
  Callback->>DB: SELECT ... FOR UPDATE (Lock Payment)
  Callback->>Service: verifyPaystackTransaction()
  Service-->>Callback: verified = true
  Callback->>DB: Update Payment/Sale + Deduct Stock
  Callback-->>Attendant: Redirect to Official Receipt
```

## 5. Entity Relationship Diagram (ERD)
```mermaid
erDiagram
  ROLES ||--o{ USERS : assigns
  USERS ||--o| CUSTOMERS : links
  CATEGORIES ||--o{ PRODUCTS : categorizes
  PRODUCTS ||--o{ JEWELRY_CERTIFICATIONS : has
  CUSTOMERS ||--o{ CUSTOM_ORDERS : places
  CUSTOM_ORDERS ||--o{ ORDER_MATERIALS : uses
  CUSTOMERS ||--o{ SALES : makes
  SALES ||--o{ SALE_ITEMS : contains
  PRODUCTS ||--o{ SALE_ITEMS : sold_in
  SALES ||--o{ PAYMENTS : paid_by
  SUPPLIERS ||--o{ PURCHASE_ORDERS : fulfills
  PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_ITEMS : includes
  PRODUCTS ||--o{ STOCK_MOVEMENTS : tracks
  CUSTOMERS ||--o{ INSURANCE_CLAIMS : files
```
