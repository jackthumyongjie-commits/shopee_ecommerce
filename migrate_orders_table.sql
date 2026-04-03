-- Migration script to add payment and shipping columns to Orders table
-- Run this script to update your database

ALTER TABLE Orders ADD COLUMN PaymentMethod VARCHAR(50) DEFAULT 'COD' AFTER OrderStatus;
ALTER TABLE Orders ADD COLUMN ShippingMethod VARCHAR(50) DEFAULT 'standard' AFTER PaymentMethod;
ALTER TABLE Orders ADD COLUMN ShippingExtra DECIMAL(10, 2) DEFAULT 0 AFTER ShippingMethod;
ALTER TABLE Orders ADD COLUMN DiscountAmount DECIMAL(10, 2) DEFAULT 0 AFTER ShippingExtra;

-- Add indexes for better query performance
CREATE INDEX idx_Orders_UserId ON Orders(UserId);
CREATE INDEX idx_Orders_OrderStatus ON Orders(OrderStatus);
CREATE INDEX idx_Orders_PaymentMethod ON Orders(PaymentMethod);
