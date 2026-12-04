
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'0001_01_01_000002_create_jobs_table',1),(4,'2026_09_29_015636_add_role_to_users_table',1),(5,'2026_09_29_023219_create_residents_table',1),(6,'2026_09_29_062102_create_health_visits_table',1),(7,'2026_09_29_075906_create_households_table',1),(8,'2026_09_30_003322_add_household_relationship_to_residents_table',1),(9,'2026_09_30_014211_ensure_relationship_to_head_on_residents_table',1),(10,'2026_09_30_052025_create_health_records_table',1),(11,'2026_09_30_054539_drop_health_visits_table',1),(12,'2026_10_01_001638_create_immunizations_table',1),(13,'2026_10_01_005637_create_maternal_cares_table',1),(14,'2026_10_01_021958_create_child_healths_table',1),(15,'2026_10_01_045644_create_senior_citizens_table',1),(16,'2026_10_02_013933_create_medical_inventories_table',1),(17,'2026_10_02_023124_create_notifications_table',1),(18,'2026_10_02_041036_create_events_table',1),(19,'2026_10_05_081134_create_certificates_table',1),(20,'2026_10_05_094100_create_announcements_table',1),(21,'2026_10_05_094200_create_announcement_recipients_table',1),(22,'2026_10_05_094300_create_announcement_sms_deliveries_table',1),(23,'2026_10_05_144658_create_audit_logs_table',1),(24,'2026_10_06_100505_create_system_settings_table',1),(25,'2026_10_06_150804_add_status_to_users_table',1),(26,'2026_10_14_161749_add_alert_low_stock_sent_to_medical_inventories_table',1),(27,'2026_10_27_103321_normalize_philippine_mobile_numbers_to_international_format',1),(28,'2026_11_16_162450_create_medical_inventory_transactions_table',1),(29,'2026_11_23_100849_add_direct_recipient_support_to_announcement_sms_deliveries_table',1),(30,'2026_11_23_104211_ensure_health_visits_table_exists',2),(31,'2026_11_23_120401_add_provider_tracking_to_announcement_sms_deliveries_table',3),(32,'2026_11_23_125726_add_sms_check_and_retry_tracking',4),(33,'2026_11_23_133515_add_provider_reason_to_announcement_sms_status_checks_table',5),(34,'2026_11_23_160846_ensure_health_records_table_exists',6),(35,'2026_11_23_222900_add_postnatal_announcement_target',7),(36,'2026_11_27_151542_add_soft_deletes_to_medical_inventories_table',8),(37,'2026_12_04_182929_create_sessions_table',9);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

