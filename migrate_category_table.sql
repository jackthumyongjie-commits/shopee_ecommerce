CREATE TABLE IF NOT EXISTS category (
    CategoryId CHAR(36) NOT NULL,
    CategoryName VARCHAR(100),
    CreateDate DATETIME,
    PRIMARY KEY (CategoryId)
);
