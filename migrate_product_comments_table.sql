CREATE TABLE IF NOT EXISTS ProductComments (
    CommentId CHAR(36) PRIMARY KEY,
    ProductId CHAR(36) NOT NULL,
    UserId CHAR(36) NOT NULL,
    CommentText TEXT NOT NULL,
    RatingValue TINYINT UNSIGNED NOT NULL DEFAULT 5,
    IsActive BOOLEAN DEFAULT TRUE,
    CreatedDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ProductId) REFERENCES Products(ProductId) ON DELETE CASCADE,
    FOREIGN KEY (UserId) REFERENCES Users(UserId) ON DELETE CASCADE,
    INDEX idx_comment_product_date (ProductId, CreatedDate DESC)
);