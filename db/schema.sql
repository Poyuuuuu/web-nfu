
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cnc_compensation_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cnc_name` varchar(100) NOT NULL COMMENT 'CNC機台名稱',
  `controller` varchar(100) DEFAULT NULL COMMENT '控制器',
  `ip` varchar(45) DEFAULT NULL COMMENT '機台IP',
  `cnc_type` varchar(50) DEFAULT NULL COMMENT 'CNC類型',
  `rotary_axis` varchar(20) DEFAULT NULL COMMENT '旋轉軸',
  `forth_new_compensate_1` decimal(12,4) DEFAULT NULL COMMENT '第四軸補正值1',
  `forth_new_compensate_2` decimal(12,4) DEFAULT NULL COMMENT '第四軸補正值2',
  `fifth_new_compensate_1` decimal(12,4) DEFAULT NULL COMMENT '第五軸補正值1',
  `fifth_new_compensate_2` decimal(12,4) DEFAULT NULL COMMENT '第五軸補正值2',
  `alpha_one_id` varchar(100) DEFAULT NULL COMMENT 'AlphaOne ID',
  `fulfill_time` datetime DEFAULT NULL COMMENT '完成時間',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_cnc_name` (`cnc_name`),
  KEY `idx_ip` (`ip`),
  KEY `idx_fulfill_time` (`fulfill_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='CNC補正資料表';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cnc_status_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pk_autonum` int(11) DEFAULT NULL COMMENT '原始資料PK_AutoNum',
  `external_id` int(11) DEFAULT NULL COMMENT '原始ID',
  `cnc_num` varchar(100) NOT NULL COMMENT '機台編號',
  `status` varchar(50) DEFAULT NULL COMMENT '狀態，例如 Idle、Offline',
  `start_time` datetime DEFAULT NULL COMMENT '開始時間',
  `end_time` varchar(50) DEFAULT NULL COMMENT '結束時間，原始資料可能只有時間',
  `interval_minutes` int(11) DEFAULT NULL COMMENT '間隔時間',
  `operation_mode` varchar(100) DEFAULT NULL COMMENT '操作模式',
  `message` varchar(255) DEFAULT NULL COMMENT '訊息',
  `cause` varchar(255) DEFAULT NULL COMMENT '原因',
  `action_text` text DEFAULT NULL COMMENT '原始Action完整文字',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_cnc_num` (`cnc_num`),
  KEY `idx_status` (`status`),
  KEY `idx_start_time` (`start_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='CNC狀態紀錄表';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `machine_models` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT '機型名稱',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_machine_model_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='機型資料表';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `machines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `machine_model_id` int(11) NOT NULL COMMENT '對應機型ID',
  `name` varchar(100) NOT NULL COMMENT '機號名稱',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_machine_name` (`name`),
  KEY `idx_machine_model_id` (`machine_model_id`),
  CONSTRAINT `fk_machines_machine_model` FOREIGN KEY (`machine_model_id`) REFERENCES `machine_models` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='機號資料表';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `machining_files` (
  `id` char(32) NOT NULL,
  `snapshot_id` bigint(20) unsigned NOT NULL,
  `slot` varchar(30) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` char(32) NOT NULL,
  `size_bytes` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `snapshot_id` (`snapshot_id`),
  CONSTRAINT `machining_files_ibfk_1` FOREIGN KEY (`snapshot_id`) REFERENCES `machining_snapshots` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `machining_snapshots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `case_name` varchar(150) NOT NULL,
  `vendor_name` varchar(150) NOT NULL,
  `material` varchar(150) NOT NULL DEFAULT '',
  `payload` longtext NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `processes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT '製程名稱',
  `standard_hours` decimal(6,2) NOT NULL DEFAULT 0.00 COMMENT '標準工時，單位：小時',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='製程資料表';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `machine_id` int(11) NOT NULL COMMENT '對應機號ID',
  `process_id` int(11) NOT NULL COMMENT '對應製程ID',
  `preparation_time` datetime DEFAULT NULL COMMENT '備料時間',
  `online_time` datetime DEFAULT NULL COMMENT '上線時間',
  `pause_time` datetime DEFAULT NULL COMMENT '暫停時間',
  `resume_time` datetime DEFAULT NULL COMMENT '恢復時間',
  `finish_time` datetime DEFAULT NULL COMMENT '完成時間',
  `working_hours` decimal(8,2) DEFAULT 0.00 COMMENT '實際工時，單位：小時',
  `acceptance_time` datetime DEFAULT NULL COMMENT '驗收時間',
  `picking_time` datetime DEFAULT NULL COMMENT '領料時間',
  `exception_time` datetime DEFAULT NULL COMMENT '異常時間',
  `skip` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否跳過，0=否，1=是',
  `status` enum('未開始','備料中','已上線','暫停中','已完成','異常','已跳過') NOT NULL DEFAULT '未開始' COMMENT '目前狀態',
  `notes` text DEFAULT NULL COMMENT '備註',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_machine_id` (`machine_id`),
  KEY `idx_process_id` (`process_id`),
  KEY `idx_status` (`status`),
  KEY `idx_finish_time` (`finish_time`),
  KEY `idx_online_time` (`online_time`),
  CONSTRAINT `fk_records_machine` FOREIGN KEY (`machine_id`) REFERENCES `machines` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_records_process` FOREIGN KEY (`process_id`) REFERENCES `processes` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='生產履歷資料表';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

