<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20240101000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create logs_sms table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            CREATE TABLE logs_sms (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT,
              parent_table ENUM('cart_order','reservation','marketing_campaign') DEFAULT NULL,
              parent_id INT UNSIGNED DEFAULT NULL,
              phone VARCHAR(100) NOT NULL,
              message MEDIUMTEXT NOT NULL,
              priority TINYINT DEFAULT 0,
              device_id VARCHAR(255) DEFAULT NULL,
              cost FLOAT NOT NULL DEFAULT 0,
              sent TINYINT UNSIGNED DEFAULT 0,
              delivered TINYINT UNSIGNED DEFAULT 0,
              error TEXT DEFAULT NULL,
              provider ENUM('inhousesms','wholesalesms','prowebsms','onverify','inhousesms-nz','inhousesms-my','inhousesms-au','inhousesms-au-marketing','inhousesms-nz-marketing') NOT NULL,
              status TINYINT NOT NULL DEFAULT 0,
              fetched_at TIMESTAMP NULL DEFAULT NULL,
              sent_at TIMESTAMP NULL DEFAULT NULL,
              delivered_at TIMESTAMP NULL DEFAULT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              send_after TIMESTAMP NULL DEFAULT NULL,
              time_zone VARCHAR(55) DEFAULT NULL,
              PRIMARY KEY (id),
              INDEX IDX_logs_sms(provider, status, priority, id)
            ) ENGINE = INNODB, AUTO_INCREMENT = 4448314, AVG_ROW_LENGTH = 269, CHARACTER SET utf8mb4, COLLATE utf8mb4_unicode_ci
        ");

        $this->addSql('ALTER TABLE logs_sms ADD INDEX IDX_cart_created_at(created_at)');
        $this->addSql('ALTER TABLE logs_sms ADD INDEX IDX_logs_sms_order_id(parent_table, parent_id)');
        $this->addSql('ALTER TABLE logs_sms ADD INDEX IDX_logs_sms_fetch(provider, status, send_after)');
        $this->addSql('ALTER TABLE logs_sms ADD INDEX IDX_logs_sms_optimized(provider, status, id, send_after, time_zone)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS logs_sms');
    }
}
