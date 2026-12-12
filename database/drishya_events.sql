-- MariaDB dump 10.19  Distrib 10.4.28-MariaDB, for osx10.10 (x86_64)
--
-- Host: 127.0.0.1    Database: drishya_events
-- ------------------------------------------------------
-- Server version	10.4.28-MariaDB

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

--
-- Table structure for table `administrative_actions`
--

DROP TABLE IF EXISTS `administrative_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `administrative_actions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` int(11) unsigned NOT NULL,
  `target_user_id` int(11) unsigned DEFAULT NULL,
  `action_type` varchar(100) NOT NULL,
  `reason` text DEFAULT NULL,
  `metadata_json` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `administrative_actions_actor_user_id_foreign` (`actor_user_id`),
  KEY `administrative_actions_target_user_id_foreign` (`target_user_id`),
  CONSTRAINT `administrative_actions_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `administrative_actions_target_user_id_foreign` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `administrative_actions`
--

LOCK TABLES `administrative_actions` WRITE;
/*!40000 ALTER TABLE `administrative_actions` DISABLE KEYS */;
/*!40000 ALTER TABLE `administrative_actions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `allocation_history`
--

DROP TABLE IF EXISTS `allocation_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `allocation_history` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `laboratory_id` int(11) unsigned DEFAULT NULL,
  `seat_id` int(11) unsigned DEFAULT NULL,
  `action` enum('allocated','reassigned','cleared','regenerated') NOT NULL DEFAULT 'allocated',
  `previous_assignee` varchar(200) DEFAULT NULL,
  `new_assignee` varchar(200) DEFAULT NULL,
  `performed_by` int(11) unsigned NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `allocation_history_event_id_foreign` (`event_id`),
  KEY `allocation_history_performed_by_foreign` (`performed_by`),
  CONSTRAINT `allocation_history_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `allocation_history_performed_by_foreign` FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `allocation_history`
--

LOCK TABLES `allocation_history` WRITE;
/*!40000 ALTER TABLE `allocation_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `allocation_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned DEFAULT NULL,
  `role_name` varchar(50) DEFAULT NULL,
  `action` varchar(120) NOT NULL,
  `module` varchar(80) NOT NULL,
  `entity_type` varchar(80) DEFAULT NULL,
  `entity_id` int(11) unsigned DEFAULT NULL,
  `description` text NOT NULL,
  `old_values_json` longtext DEFAULT NULL,
  `new_values_json` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `module_created_at` (`module`,`created_at`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `certificate_revocations`
--

DROP TABLE IF EXISTS `certificate_revocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `certificate_revocations` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `certificate_id` int(11) unsigned NOT NULL,
  `revoked_by` int(11) unsigned NOT NULL,
  `reason` text NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `certificate_revocations_certificate_id_foreign` (`certificate_id`),
  KEY `certificate_revocations_revoked_by_foreign` (`revoked_by`),
  CONSTRAINT `certificate_revocations_certificate_id_foreign` FOREIGN KEY (`certificate_id`) REFERENCES `certificates` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `certificate_revocations_revoked_by_foreign` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `certificate_revocations`
--

LOCK TABLES `certificate_revocations` WRITE;
/*!40000 ALTER TABLE `certificate_revocations` DISABLE KEYS */;
/*!40000 ALTER TABLE `certificate_revocations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `certificate_templates`
--

DROP TABLE IF EXISTS `certificate_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `certificate_templates` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned DEFAULT NULL,
  `title` varchar(160) NOT NULL,
  `category` enum('participation','first_place','second_place','third_place','special') NOT NULL DEFAULT 'participation',
  `background_path` varchar(255) DEFAULT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `signature_path` varchar(255) DEFAULT NULL,
  `signatory_name` varchar(120) NOT NULL DEFAULT 'Dr. Coordinator',
  `signatory_title` varchar(120) NOT NULL DEFAULT 'Event Convener',
  `header_text` varchar(200) NOT NULL DEFAULT 'CERTIFICATE OF ACHIEVEMENT',
  `body_template` text NOT NULL,
  `primary_color` varchar(20) NOT NULL DEFAULT '#1e293b',
  `accent_color` varchar(20) NOT NULL DEFAULT '#2563eb',
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `certificate_templates_event_id_foreign` (`event_id`),
  KEY `certificate_templates_created_by_foreign` (`created_by`),
  CONSTRAINT `certificate_templates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `certificate_templates_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `certificate_templates`
--

LOCK TABLES `certificate_templates` WRITE;
/*!40000 ALTER TABLE `certificate_templates` DISABLE KEYS */;
/*!40000 ALTER TABLE `certificate_templates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `certificate_verification_logs`
--

DROP TABLE IF EXISTS `certificate_verification_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `certificate_verification_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `certificate_id` int(11) unsigned DEFAULT NULL,
  `queried_uid` varchar(80) NOT NULL,
  `verification_method` enum('id_lookup','qr_scan') NOT NULL DEFAULT 'id_lookup',
  `result_status` enum('valid','revoked','invalid') NOT NULL DEFAULT 'valid',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `certificate_verification_logs_certificate_id_foreign` (`certificate_id`),
  CONSTRAINT `certificate_verification_logs_certificate_id_foreign` FOREIGN KEY (`certificate_id`) REFERENCES `certificates` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `certificate_verification_logs`
--

LOCK TABLES `certificate_verification_logs` WRITE;
/*!40000 ALTER TABLE `certificate_verification_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `certificate_verification_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `certificates`
--

DROP TABLE IF EXISTS `certificates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `certificates` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `certificate_uid` varchar(60) NOT NULL,
  `verification_token` varchar(64) NOT NULL,
  `event_id` int(11) unsigned NOT NULL,
  `template_id` int(11) unsigned DEFAULT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `team_id` int(11) unsigned DEFAULT NULL,
  `category` enum('participation','first_place','second_place','third_place','special') NOT NULL DEFAULT 'participation',
  `holder_name` varchar(150) NOT NULL,
  `team_name` varchar(150) DEFAULT NULL,
  `college_name` varchar(180) DEFAULT NULL,
  `event_name` varchar(200) NOT NULL,
  `achievement_title` varchar(160) NOT NULL,
  `qr_code_path` varchar(255) DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `status` enum('valid','revoked') NOT NULL DEFAULT 'valid',
  `issued_by` int(11) unsigned NOT NULL,
  `issued_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificate_uid` (`certificate_uid`),
  UNIQUE KEY `verification_token` (`verification_token`),
  KEY `certificates_template_id_foreign` (`template_id`),
  KEY `certificates_user_id_foreign` (`user_id`),
  KEY `certificates_team_id_foreign` (`team_id`),
  KEY `event_id_user_id_category` (`event_id`,`user_id`,`category`),
  CONSTRAINT `certificates_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `certificates_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `certificates_template_id_foreign` FOREIGN KEY (`template_id`) REFERENCES `certificate_templates` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `certificates_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `certificates`
--

LOCK TABLES `certificates` WRITE;
/*!40000 ALTER TABLE `certificates` DISABLE KEYS */;
/*!40000 ALTER TABLE `certificates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chatbot_conversations`
--

DROP TABLE IF EXISTS `chatbot_conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chatbot_conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned DEFAULT NULL,
  `session_token` varchar(80) NOT NULL,
  `user_role` varchar(40) NOT NULL DEFAULT 'guest',
  `user_message` text NOT NULL,
  `bot_reply` text NOT NULL,
  `matched_faq_id` int(11) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `chatbot_conversations_matched_faq_id_foreign` (`matched_faq_id`),
  KEY `user_id_session_token` (`user_id`,`session_token`),
  CONSTRAINT `chatbot_conversations_matched_faq_id_foreign` FOREIGN KEY (`matched_faq_id`) REFERENCES `chatbot_faqs` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `chatbot_conversations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chatbot_conversations`
--

LOCK TABLES `chatbot_conversations` WRITE;
/*!40000 ALTER TABLE `chatbot_conversations` DISABLE KEYS */;
/*!40000 ALTER TABLE `chatbot_conversations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chatbot_faqs`
--

DROP TABLE IF EXISTS `chatbot_faqs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chatbot_faqs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `category` varchar(80) NOT NULL,
  `role_scope` enum('all','student','judge','teacher','college_president','super_admin','verifier') NOT NULL DEFAULT 'all',
  `question` varchar(255) NOT NULL,
  `keywords` varchar(255) NOT NULL,
  `answer` text NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `role_scope_is_active` (`role_scope`,`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chatbot_faqs`
--

LOCK TABLES `chatbot_faqs` WRITE;
/*!40000 ALTER TABLE `chatbot_faqs` DISABLE KEYS */;
INSERT INTO `chatbot_faqs` VALUES (1,'Registration','all','How do I register and verify my Gmail?','register,registration,otp,gmail,google,verify','Open Student/User Registration, fill in your complete details, and enter the 6-digit OTP sent to your Gmail (or use Google verification) to activate your account.',1,1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(2,'Password','all','How do I reset a forgotten password?','forgot,password,reset,otp,gmail','Click Forgot Password on the Sign In page, enter your registered Gmail, and enter the 6-digit OTP sent to your inbox to set a new password.',2,1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(3,'Submissions','student','How do project submissions and deadlines work?','submit,submission,github,deadline,lock','Submit your GitHub repository URL and documentation before the round deadline. Submissions lock automatically once the deadline passes.',3,1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(4,'Evaluation','judge','How does anonymous evaluation work?','judge,anonymous,blind,rubric,score','Judges evaluate projects strictly by Anonymous ID without seeing participant, team, or college names. Scores lock upon submission.',4,1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(5,'3D Labs','all','How does AI 3D lab allocation work?','lab,3d,ai,image,seat,team,core','Coordinators upload a lab photo or floor plan. The AI visibility check verifies desks and layouts, then places Teams, Participants, Judges, and Core Committee into 3D stations.',5,1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14');
/*!40000 ALTER TABLE `chatbot_faqs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `colleges`
--

DROP TABLE IF EXISTS `colleges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `colleges` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(180) NOT NULL,
  `code` varchar(40) NOT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `contact_email` varchar(150) DEFAULT NULL,
  `contact_phone` varchar(30) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `colleges`
--

LOCK TABLES `colleges` WRITE;
/*!40000 ALTER TABLE `colleges` DISABLE KEYS */;
/*!40000 ALTER TABLE `colleges` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `duplicate_detection_logs`
--

DROP TABLE IF EXISTS `duplicate_detection_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `duplicate_detection_logs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `submission_id` int(11) unsigned NOT NULL,
  `matched_submission_id` int(11) unsigned NOT NULL,
  `match_type` enum('repo_url','project_title','file_hash','description_similarity') NOT NULL DEFAULT 'repo_url',
  `similarity_score` decimal(5,2) NOT NULL DEFAULT 100.00,
  `details` text DEFAULT NULL,
  `review_status` enum('pending','cleared','confirmed_duplicate') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) unsigned DEFAULT NULL,
  `review_notes` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `detected_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `duplicate_detection_logs_submission_id_foreign` (`submission_id`),
  KEY `duplicate_detection_logs_matched_submission_id_foreign` (`matched_submission_id`),
  KEY `event_id_review_status` (`event_id`,`review_status`),
  CONSTRAINT `duplicate_detection_logs_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `duplicate_detection_logs_matched_submission_id_foreign` FOREIGN KEY (`matched_submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `duplicate_detection_logs_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `duplicate_detection_logs`
--

LOCK TABLES `duplicate_detection_logs` WRITE;
/*!40000 ALTER TABLE `duplicate_detection_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `duplicate_detection_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `evaluation_feedback`
--

DROP TABLE IF EXISTS `evaluation_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `evaluation_feedback` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` int(11) unsigned NOT NULL,
  `submission_id` int(11) unsigned NOT NULL,
  `round_id` int(11) unsigned NOT NULL,
  `judge_user_id` int(11) unsigned NOT NULL,
  `overall_feedback` text DEFAULT NULL,
  `suggestions` text DEFAULT NULL,
  `strengths` text DEFAULT NULL,
  `improvements` text DEFAULT NULL,
  `total_score` decimal(8,2) NOT NULL DEFAULT 0.00,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assignment_id` (`assignment_id`),
  KEY `evaluation_feedback_submission_id_foreign` (`submission_id`),
  KEY `evaluation_feedback_round_id_foreign` (`round_id`),
  KEY `evaluation_feedback_judge_user_id_foreign` (`judge_user_id`),
  CONSTRAINT `evaluation_feedback_assignment_id_foreign` FOREIGN KEY (`assignment_id`) REFERENCES `judge_assignments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `evaluation_feedback_judge_user_id_foreign` FOREIGN KEY (`judge_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `evaluation_feedback_round_id_foreign` FOREIGN KEY (`round_id`) REFERENCES `event_rounds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `evaluation_feedback_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `evaluation_feedback`
--

LOCK TABLES `evaluation_feedback` WRITE;
/*!40000 ALTER TABLE `evaluation_feedback` DISABLE KEYS */;
/*!40000 ALTER TABLE `evaluation_feedback` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `evaluation_locks`
--

DROP TABLE IF EXISTS `evaluation_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `evaluation_locks` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` int(11) unsigned NOT NULL,
  `is_locked` tinyint(1) NOT NULL DEFAULT 1,
  `locked_at` datetime DEFAULT NULL,
  `reopened_by` int(11) unsigned DEFAULT NULL,
  `reopen_reason` text DEFAULT NULL,
  `reopened_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assignment_id` (`assignment_id`),
  CONSTRAINT `evaluation_locks_assignment_id_foreign` FOREIGN KEY (`assignment_id`) REFERENCES `judge_assignments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `evaluation_locks`
--

LOCK TABLES `evaluation_locks` WRITE;
/*!40000 ALTER TABLE `evaluation_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `evaluation_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `evaluation_rubrics`
--

DROP TABLE IF EXISTS `evaluation_rubrics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `evaluation_rubrics` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned DEFAULT NULL,
  `title` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `is_template` tinyint(1) NOT NULL DEFAULT 0,
  `total_max_marks` decimal(8,2) NOT NULL DEFAULT 100.00,
  `created_by` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `evaluation_rubrics_created_by_foreign` (`created_by`),
  KEY `event_id` (`event_id`),
  CONSTRAINT `evaluation_rubrics_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `evaluation_rubrics_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `evaluation_rubrics`
--

LOCK TABLES `evaluation_rubrics` WRITE;
/*!40000 ALTER TABLE `evaluation_rubrics` DISABLE KEYS */;
/*!40000 ALTER TABLE `evaluation_rubrics` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `evaluation_scores`
--

DROP TABLE IF EXISTS `evaluation_scores`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `evaluation_scores` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` int(11) unsigned NOT NULL,
  `event_id` int(11) unsigned NOT NULL,
  `round_id` int(11) unsigned NOT NULL,
  `submission_id` int(11) unsigned NOT NULL,
  `judge_user_id` int(11) unsigned NOT NULL,
  `criterion_id` int(11) unsigned NOT NULL,
  `marks_awarded` decimal(8,2) NOT NULL,
  `max_marks` decimal(8,2) NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assignment_id_criterion_id` (`assignment_id`,`criterion_id`),
  KEY `evaluation_scores_round_id_foreign` (`round_id`),
  KEY `evaluation_scores_submission_id_foreign` (`submission_id`),
  KEY `evaluation_scores_judge_user_id_foreign` (`judge_user_id`),
  KEY `evaluation_scores_criterion_id_foreign` (`criterion_id`),
  KEY `event_id_round_id_submission_id` (`event_id`,`round_id`,`submission_id`),
  CONSTRAINT `evaluation_scores_assignment_id_foreign` FOREIGN KEY (`assignment_id`) REFERENCES `judge_assignments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `evaluation_scores_criterion_id_foreign` FOREIGN KEY (`criterion_id`) REFERENCES `rubric_criteria` (`id`) ON DELETE CASCADE,
  CONSTRAINT `evaluation_scores_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `evaluation_scores_judge_user_id_foreign` FOREIGN KEY (`judge_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `evaluation_scores_round_id_foreign` FOREIGN KEY (`round_id`) REFERENCES `event_rounds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `evaluation_scores_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `evaluation_scores`
--

LOCK TABLES `evaluation_scores` WRITE;
/*!40000 ALTER TABLE `evaluation_scores` DISABLE KEYS */;
/*!40000 ALTER TABLE `evaluation_scores` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_categories`
--

DROP TABLE IF EXISTS `event_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_categories` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `icon` varchar(60) NOT NULL DEFAULT 'bi-trophy',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_categories`
--

LOCK TABLES `event_categories` WRITE;
/*!40000 ALTER TABLE `event_categories` DISABLE KEYS */;
INSERT INTO `event_categories` VALUES (1,'Hackathon','hackathon','Multi-round software and hardware hackathons','bi-cpu',1,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(2,'Project Competition','project-competition','Technical project and prototype showcases','bi-lightbulb',1,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(3,'Coding Contest','coding-contest','Algorithmic and problem-solving contests','bi-code-slash',1,'2026-12-09 14:49:14','2026-12-09 14:49:14');
/*!40000 ALTER TABLE `event_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_checkins`
--

DROP TABLE IF EXISTS `event_checkins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_checkins` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pass_id` int(11) unsigned NOT NULL,
  `event_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `verified_by` int(11) unsigned NOT NULL,
  `verification_method` enum('qr_scan','manual') NOT NULL DEFAULT 'qr_scan',
  `checkin_status` enum('checked_in') NOT NULL DEFAULT 'checked_in',
  `checked_in_at` datetime DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pass_id` (`pass_id`),
  KEY `event_checkins_user_id_foreign` (`user_id`),
  KEY `event_checkins_verified_by_foreign` (`verified_by`),
  KEY `event_id_checked_in_at` (`event_id`,`checked_in_at`),
  CONSTRAINT `event_checkins_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_checkins_pass_id_foreign` FOREIGN KEY (`pass_id`) REFERENCES `event_passes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_checkins_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_checkins_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_checkins`
--

LOCK TABLES `event_checkins` WRITE;
/*!40000 ALTER TABLE `event_checkins` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_checkins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_expenses`
--

DROP TABLE IF EXISTS `event_expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_expenses` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `category_id` int(11) unsigned NOT NULL,
  `title` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `expense_date` date NOT NULL,
  `vendor_name` varchar(150) DEFAULT NULL,
  `payment_mode` enum('cash','upi','bank_transfer','card') NOT NULL DEFAULT 'upi',
  `created_by` int(11) unsigned NOT NULL,
  `updated_by` int(11) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `event_expenses_category_id_foreign` (`category_id`),
  KEY `event_expenses_created_by_foreign` (`created_by`),
  KEY `event_id_category_id` (`event_id`,`category_id`),
  CONSTRAINT `event_expenses_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_expenses_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_expenses_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_expenses`
--

LOCK TABLES `event_expenses` WRITE;
/*!40000 ALTER TABLE `event_expenses` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_expenses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_passes`
--

DROP TABLE IF EXISTS `event_passes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_passes` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pass_uid` varchar(60) NOT NULL,
  `qr_token` varchar(64) NOT NULL,
  `event_id` int(11) unsigned NOT NULL,
  `registration_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `team_id` int(11) unsigned DEFAULT NULL,
  `holder_name` varchar(150) NOT NULL,
  `college_name` varchar(180) DEFAULT NULL,
  `team_name` varchar(150) DEFAULT NULL,
  `venue` varchar(200) NOT NULL,
  `event_date_label` varchar(100) NOT NULL,
  `qr_code_path` varchar(255) DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `status` enum('active','checked_in','cancelled') NOT NULL DEFAULT 'active',
  `generated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pass_uid` (`pass_uid`),
  UNIQUE KEY `qr_token` (`qr_token`),
  UNIQUE KEY `event_id_registration_id` (`event_id`,`registration_id`),
  KEY `event_passes_registration_id_foreign` (`registration_id`),
  KEY `event_passes_user_id_foreign` (`user_id`),
  KEY `event_passes_team_id_foreign` (`team_id`),
  CONSTRAINT `event_passes_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_passes_registration_id_foreign` FOREIGN KEY (`registration_id`) REFERENCES `registrations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_passes_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `event_passes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_passes`
--

LOCK TABLES `event_passes` WRITE;
/*!40000 ALTER TABLE `event_passes` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_passes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_permissions`
--

DROP TABLE IF EXISTS `event_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_permissions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `permission_type` enum('coordinator','co_organizer','pass_verifier','core_committee') NOT NULL DEFAULT 'coordinator',
  `granted_by` int(11) unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_id_user_id_permission_type` (`event_id`,`user_id`,`permission_type`),
  KEY `event_permissions_user_id_foreign` (`user_id`),
  KEY `event_permissions_granted_by_foreign` (`granted_by`),
  CONSTRAINT `event_permissions_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_permissions_granted_by_foreign` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_permissions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_permissions`
--

LOCK TABLES `event_permissions` WRITE;
/*!40000 ALTER TABLE `event_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_rounds`
--

DROP TABLE IF EXISTS `event_rounds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_rounds` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `round_number` int(11) NOT NULL,
  `round_name` varchar(140) NOT NULL,
  `description` text DEFAULT NULL,
  `start_date` datetime DEFAULT NULL,
  `end_date` datetime DEFAULT NULL,
  `submission_deadline` datetime DEFAULT NULL,
  `max_marks` decimal(8,2) NOT NULL DEFAULT 100.00,
  `weightage` decimal(5,2) NOT NULL DEFAULT 100.00,
  `judges_required` int(11) NOT NULL DEFAULT 2,
  `qualification_type` enum('all','top_n','min_score') NOT NULL DEFAULT 'all',
  `qualification_value` decimal(8,2) DEFAULT NULL,
  `is_final_round` tinyint(1) NOT NULL DEFAULT 0,
  `rubric_id` int(11) unsigned DEFAULT NULL,
  `status` enum('upcoming','active','submission_closed','evaluating','completed') NOT NULL DEFAULT 'upcoming',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_id_round_number` (`event_id`,`round_number`),
  KEY `event_rounds_rubric_id_foreign` (`rubric_id`),
  CONSTRAINT `event_rounds_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_rounds_rubric_id_foreign` FOREIGN KEY (`rubric_id`) REFERENCES `evaluation_rubrics` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_rounds`
--

LOCK TABLES `event_rounds` WRITE;
/*!40000 ALTER TABLE `event_rounds` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_rounds` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_rules`
--

DROP TABLE IF EXISTS `event_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_rules` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `rule_title` varchar(160) NOT NULL,
  `rule_description` text NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `event_id` (`event_id`),
  CONSTRAINT `event_rules_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_rules`
--

LOCK TABLES `event_rules` WRITE;
/*!40000 ALTER TABLE `event_rules` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_rules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_settings`
--

DROP TABLE IF EXISTS `event_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_settings` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `auto_approve_registration` tinyint(1) NOT NULL DEFAULT 0,
  `require_kyc` tinyint(1) NOT NULL DEFAULT 1,
  `auto_generate_pass` tinyint(1) NOT NULL DEFAULT 1,
  `anonymous_evaluation` tinyint(1) NOT NULL DEFAULT 1,
  `score_aggregation_method` enum('average','weighted_average','sum') NOT NULL DEFAULT 'weighted_average',
  `tie_breaker_rule` enum('final_round_score','earliest_submission','manual') NOT NULL DEFAULT 'final_round_score',
  `allow_late_submission` tinyint(1) NOT NULL DEFAULT 0,
  `generate_group_credentials` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_id` (`event_id`),
  CONSTRAINT `event_settings_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_settings`
--

LOCK TABLES `event_settings` WRITE;
/*!40000 ALTER TABLE `event_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `events`
--

DROP TABLE IF EXISTS `events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `events` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `college_id` int(11) unsigned NOT NULL,
  `category_id` int(11) unsigned DEFAULT NULL,
  `created_by` int(11) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `slug` varchar(220) NOT NULL,
  `description` text NOT NULL,
  `banner_path` varchar(255) DEFAULT NULL,
  `event_type` enum('hackathon','project_competition','coding_contest','symposium','workshop') NOT NULL DEFAULT 'hackathon',
  `organizing_department` varchar(150) DEFAULT NULL,
  `venue` varchar(200) NOT NULL,
  `start_date` datetime NOT NULL,
  `end_date` datetime NOT NULL,
  `registration_start` datetime NOT NULL,
  `registration_deadline` datetime NOT NULL,
  `max_participants` int(11) NOT NULL DEFAULT 200,
  `is_team_event` tinyint(1) NOT NULL DEFAULT 1,
  `min_team_size` int(11) NOT NULL DEFAULT 1,
  `max_team_size` int(11) NOT NULL DEFAULT 4,
  `registration_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_rounds` int(11) NOT NULL DEFAULT 3,
  `status` enum('draft','upcoming','registration_open','registration_closed','ongoing','evaluation','results_published','completed','cancelled') NOT NULL DEFAULT 'draft',
  `results_published_at` datetime DEFAULT NULL,
  `marks_revealed` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `events_category_id_foreign` (`category_id`),
  KEY `college_id_status` (`college_id`,`status`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `events_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `event_categories` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `events_college_id_foreign` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `events_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `events`
--

LOCK TABLES `events` WRITE;
/*!40000 ALTER TABLE `events` DISABLE KEYS */;
/*!40000 ALTER TABLE `events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expense_attachments`
--

DROP TABLE IF EXISTS `expense_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `expense_attachments` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `expense_id` int(11) unsigned NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `mime_type` varchar(120) DEFAULT NULL,
  `file_size` int(11) unsigned NOT NULL DEFAULT 0,
  `uploaded_by` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `expense_attachments_expense_id_foreign` (`expense_id`),
  KEY `expense_attachments_uploaded_by_foreign` (`uploaded_by`),
  CONSTRAINT `expense_attachments_expense_id_foreign` FOREIGN KEY (`expense_id`) REFERENCES `event_expenses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `expense_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expense_attachments`
--

LOCK TABLES `expense_attachments` WRITE;
/*!40000 ALTER TABLE `expense_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `expense_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expense_categories`
--

DROP TABLE IF EXISTS `expense_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `expense_categories` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expense_categories`
--

LOCK TABLES `expense_categories` WRITE;
/*!40000 ALTER TABLE `expense_categories` DISABLE KEYS */;
INSERT INTO `expense_categories` VALUES (1,'Catering & Refreshments','catering-refreshments','Meals and refreshments for participants and guests',1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(2,'Prizes & Certificates','prizes-certificates','Awards, trophies, and printing expenses',1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(3,'Infrastructure & Labs','infrastructure-labs','Lab setup, power, networking, and AV',1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14'),(4,'Marketing & Stationery','marketing-stationery','Banners, badges, and stationery',1,NULL,'2026-12-09 14:49:14','2026-12-09 14:49:14');
/*!40000 ALTER TABLE `expense_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `file_upload_records`
--

DROP TABLE IF EXISTS `file_upload_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `file_upload_records` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned DEFAULT NULL,
  `module` varchar(60) NOT NULL,
  `disk_path` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `mime_type` varchar(120) DEFAULT NULL,
  `file_size` int(11) unsigned NOT NULL DEFAULT 0,
  `sha256_hash` varchar(64) DEFAULT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `file_upload_records_user_id_foreign` (`user_id`),
  CONSTRAINT `file_upload_records_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `file_upload_records`
--

LOCK TABLES `file_upload_records` WRITE;
/*!40000 ALTER TABLE `file_upload_records` DISABLE KEYS */;
/*!40000 ALTER TABLE `file_upload_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `judge_assignments`
--

DROP TABLE IF EXISTS `judge_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `judge_assignments` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `round_id` int(11) unsigned NOT NULL,
  `judge_user_id` int(11) unsigned NOT NULL,
  `submission_id` int(11) unsigned NOT NULL,
  `assigned_by` int(11) unsigned NOT NULL,
  `assignment_status` enum('assigned','in_progress','submitted','reopened') NOT NULL DEFAULT 'assigned',
  `assigned_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `round_id_judge_user_id_submission_id` (`round_id`,`judge_user_id`,`submission_id`),
  KEY `judge_assignments_event_id_foreign` (`event_id`),
  KEY `judge_assignments_submission_id_foreign` (`submission_id`),
  KEY `judge_user_id_assignment_status` (`judge_user_id`,`assignment_status`),
  CONSTRAINT `judge_assignments_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `judge_assignments_judge_user_id_foreign` FOREIGN KEY (`judge_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `judge_assignments_round_id_foreign` FOREIGN KEY (`round_id`) REFERENCES `event_rounds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `judge_assignments_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `judge_assignments`
--

LOCK TABLES `judge_assignments` WRITE;
/*!40000 ALTER TABLE `judge_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `judge_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `judge_profiles`
--

DROP TABLE IF EXISTS `judge_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `judge_profiles` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `event_id` int(11) unsigned DEFAULT NULL,
  `organization` varchar(150) DEFAULT NULL,
  `designation` varchar(120) DEFAULT NULL,
  `expertise_area` varchar(200) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `created_by` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `judge_profiles_event_id_foreign` (`event_id`),
  CONSTRAINT `judge_profiles_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `judge_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `judge_profiles`
--

LOCK TABLES `judge_profiles` WRITE;
/*!40000 ALTER TABLE `judge_profiles` DISABLE KEYS */;
/*!40000 ALTER TABLE `judge_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kyc_documents`
--

DROP TABLE IF EXISTS `kyc_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kyc_documents` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `registration_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `full_name_on_id` varchar(150) NOT NULL,
  `college_id_number` varchar(80) NOT NULL,
  `document_type` enum('college_id','govt_id') NOT NULL DEFAULT 'college_id',
  `file_path` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_hash` varchar(64) DEFAULT NULL,
  `verification_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `verified_by` int(11) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kyc_documents_user_id_foreign` (`user_id`),
  KEY `registration_id_verification_status` (`registration_id`,`verification_status`),
  CONSTRAINT `kyc_documents_registration_id_foreign` FOREIGN KEY (`registration_id`) REFERENCES `registrations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `kyc_documents_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kyc_documents`
--

LOCK TABLES `kyc_documents` WRITE;
/*!40000 ALTER TABLE `kyc_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `kyc_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `laboratories`
--

DROP TABLE IF EXISTS `laboratories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `laboratories` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `college_id` int(11) unsigned DEFAULT NULL,
  `name` varchar(140) NOT NULL,
  `room_code` varchar(40) NOT NULL,
  `building` varchar(100) DEFAULT NULL,
  `floor` varchar(40) DEFAULT NULL,
  `lab_image_path` varchar(255) DEFAULT NULL,
  `ai_status` enum('none','verified','rejected') DEFAULT 'none',
  `ai_feedback` text DEFAULT NULL,
  `ai_analysis_json` longtext DEFAULT NULL,
  `rows_count` int(11) NOT NULL DEFAULT 4,
  `cols_count` int(11) NOT NULL DEFAULT 6,
  `total_capacity` int(11) NOT NULL DEFAULT 24,
  `available_systems` int(11) NOT NULL DEFAULT 24,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `room_code` (`room_code`),
  KEY `laboratories_college_id_foreign` (`college_id`),
  CONSTRAINT `laboratories_college_id_foreign` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `laboratories`
--

LOCK TABLES `laboratories` WRITE;
/*!40000 ALTER TABLE `laboratories` DISABLE KEYS */;
/*!40000 ALTER TABLE `laboratories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `laboratory_allocations`
--

DROP TABLE IF EXISTS `laboratory_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `laboratory_allocations` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `laboratory_id` int(11) unsigned NOT NULL,
  `seat_id` int(11) unsigned NOT NULL,
  `assignee_type` enum('participant','team','judge','core_committee') NOT NULL DEFAULT 'participant',
  `user_id` int(11) unsigned DEFAULT NULL,
  `team_id` int(11) unsigned DEFAULT NULL,
  `allocated_by` int(11) unsigned NOT NULL,
  `allocation_mode` enum('auto','manual') NOT NULL DEFAULT 'auto',
  `status` enum('allocated','checked_in','released') NOT NULL DEFAULT 'allocated',
  `allocated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_id_seat_id` (`event_id`,`seat_id`),
  KEY `laboratory_allocations_laboratory_id_foreign` (`laboratory_id`),
  KEY `laboratory_allocations_seat_id_foreign` (`seat_id`),
  KEY `laboratory_allocations_user_id_foreign` (`user_id`),
  KEY `laboratory_allocations_team_id_foreign` (`team_id`),
  KEY `event_id_user_id` (`event_id`,`user_id`),
  CONSTRAINT `laboratory_allocations_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `laboratory_allocations_laboratory_id_foreign` FOREIGN KEY (`laboratory_id`) REFERENCES `laboratories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `laboratory_allocations_seat_id_foreign` FOREIGN KEY (`seat_id`) REFERENCES `laboratory_seats` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `laboratory_allocations_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `laboratory_allocations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `laboratory_allocations`
--

LOCK TABLES `laboratory_allocations` WRITE;
/*!40000 ALTER TABLE `laboratory_allocations` DISABLE KEYS */;
/*!40000 ALTER TABLE `laboratory_allocations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `laboratory_seats`
--

DROP TABLE IF EXISTS `laboratory_seats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `laboratory_seats` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `laboratory_id` int(11) unsigned NOT NULL,
  `seat_label` varchar(20) NOT NULL,
  `row_num` int(11) NOT NULL,
  `col_num` int(11) NOT NULL,
  `system_code` varchar(40) DEFAULT NULL,
  `seat_type` enum('participant','judge','core_committee','disabled') NOT NULL DEFAULT 'participant',
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `laboratory_id_row_num_col_num` (`laboratory_id`,`row_num`,`col_num`),
  CONSTRAINT `laboratory_seats_laboratory_id_foreign` FOREIGN KEY (`laboratory_id`) REFERENCES `laboratories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `laboratory_seats`
--

LOCK TABLES `laboratory_seats` WRITE;
/*!40000 ALTER TABLE `laboratory_seats` DISABLE KEYS */;
/*!40000 ALTER TABLE `laboratory_seats` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_logs`
--

DROP TABLE IF EXISTS `login_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_logs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned DEFAULT NULL,
  `email_or_username` varchar(150) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `status` enum('success','failed','locked') NOT NULL DEFAULT 'success',
  `failure_reason` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `login_logs_user_id_foreign` (`user_id`),
  KEY `email_or_username_created_at` (`email_or_username`,`created_at`),
  CONSTRAINT `login_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_logs`
--

LOCK TABLES `login_logs` WRITE;
/*!40000 ALTER TABLE `login_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `version` varchar(255) NOT NULL,
  `class` varchar(255) NOT NULL,
  `group` varchar(255) NOT NULL,
  `namespace` varchar(255) NOT NULL,
  `time` int(11) NOT NULL,
  `batch` int(11) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'2026-12-01-000001','App\\Database\\Migrations\\CreateAuthAndCoreTables','default','App',1796827753,1),(2,'2026-12-01-000002','App\\Database\\Migrations\\CreateEventManagementTables','default','App',1796827753,1),(3,'2026-12-01-000003','App\\Database\\Migrations\\CreateRegistrationAndSubmissionTables','default','App',1796827754,1),(4,'2026-12-01-000004','App\\Database\\Migrations\\CreateEvaluationAndAuditTables','default','App',1796827754,1),(5,'2026-12-01-000005','App\\Database\\Migrations\\CreateLabNotificationChatbotTables','default','App',1796827754,1),(6,'2026-12-01-000006','App\\Database\\Migrations\\CreateCertificatesPassesExpensesTables','default','App',1796827754,1),(7,'2026-12-09-000007','App\\Database\\Migrations\\EnhanceLaboratoriesForImagesAndCoreZones','default','App',1796827754,1),(8,'2026-12-09-000008','App\\Database\\Migrations\\AddVerificationOtpAndLabAiColumns','default','App',1796827754,1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_templates`
--

DROP TABLE IF EXISTS `notification_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notification_templates` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `template_key` varchar(80) NOT NULL,
  `title_template` varchar(200) NOT NULL,
  `message_template` text NOT NULL,
  `channel` enum('in_app','email','both') NOT NULL DEFAULT 'in_app',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `template_key` (`template_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_templates`
--

LOCK TABLES `notification_templates` WRITE;
/*!40000 ALTER TABLE `notification_templates` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_templates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `event_id` int(11) unsigned DEFAULT NULL,
  `type` varchar(60) NOT NULL DEFAULT 'info',
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `action_url` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_event_id_foreign` (`event_id`),
  KEY `user_id_is_read_created_at` (`user_id`,`is_read`,`created_at`),
  CONSTRAINT `notifications_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `notifications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `participant_profiles`
--

DROP TABLE IF EXISTS `participant_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `participant_profiles` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `college_id` int(11) unsigned DEFAULT NULL,
  `roll_number` varchar(60) DEFAULT NULL,
  `department` varchar(120) DEFAULT NULL,
  `academic_year` varchar(40) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `github_url` varchar(255) DEFAULT NULL,
  `portfolio_url` varchar(255) DEFAULT NULL,
  `skills` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `participant_profiles_college_id_foreign` (`college_id`),
  CONSTRAINT `participant_profiles_college_id_foreign` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `participant_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `participant_profiles`
--

LOCK TABLES `participant_profiles` WRITE;
/*!40000 ALTER TABLE `participant_profiles` DISABLE KEYS */;
/*!40000 ALTER TABLE `participant_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pass_verification_logs`
--

DROP TABLE IF EXISTS `pass_verification_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pass_verification_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `pass_id` int(11) unsigned DEFAULT NULL,
  `queried_pass_uid` varchar(80) NOT NULL,
  `event_id` int(11) unsigned DEFAULT NULL,
  `verified_by` int(11) unsigned DEFAULT NULL,
  `verification_method` enum('qr_scan','manual') NOT NULL DEFAULT 'qr_scan',
  `result_status` enum('valid','invalid','already_checked_in','wrong_event','cancelled_registration') NOT NULL DEFAULT 'valid',
  `ip_address` varchar(45) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pass_verification_logs_pass_id_foreign` (`pass_id`),
  CONSTRAINT `pass_verification_logs_pass_id_foreign` FOREIGN KEY (`pass_id`) REFERENCES `event_passes` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pass_verification_logs`
--

LOCK TABLES `pass_verification_logs` WRITE;
/*!40000 ALTER TABLE `pass_verification_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `pass_verification_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `module` varchar(60) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES (1,'users.manage','users','Manage all user accounts and roles','2026-12-09 14:49:14'),(2,'colleges.manage','colleges','Create and manage colleges','2026-12-09 14:49:14'),(3,'settings.manage','settings','Configure platform settings','2026-12-09 14:49:14'),(4,'audit.view','audit','View platform and result audit logs','2026-12-09 14:49:14'),(5,'events.create','events','Create and edit events','2026-12-09 14:49:14'),(6,'events.manage','events','Manage rounds, topics, rules, and status','2026-12-09 14:49:14'),(7,'participants.manage','registrations','Approve registrations and verify KYC','2026-12-09 14:49:14'),(8,'submissions.manage','submissions','Review submissions, duplicates, and repository checks','2026-12-09 14:49:14'),(9,'rubrics.manage','evaluations','Create and manage scoring rubrics','2026-12-09 14:49:14'),(10,'judges.assign','evaluations','Create judge accounts and assign projects','2026-12-09 14:49:14'),(11,'evaluations.score','evaluations','Submit anonymous project evaluations','2026-12-09 14:49:14'),(12,'results.calculate','results','Calculate, approve, and publish results','2026-12-09 14:49:14'),(13,'labs.manage','laboratories','Manage laboratories and seating allocations','2026-12-09 14:49:14'),(14,'certificates.manage','certificates','Design, issue, and revoke certificates','2026-12-09 14:49:14'),(15,'passes.verify','passes','Scan and verify event passes on event day','2026-12-09 14:49:14'),(16,'expenses.manage','expenses','Add, edit, and delete event expenses','2026-12-09 14:49:14'),(17,'expense_types.manage','expenses','Configure platform expense categories','2026-12-09 14:49:14'),(18,'reports.view','reports','View and export event analytics and reports','2026-12-09 14:49:14'),(19,'chatbot.manage','chatbot','Manage chatbot FAQs','2026-12-09 14:49:14'),(20,'student.participate','student','Register, join teams, submit projects, view marks & downloads','2026-12-09 14:49:14');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `project_submissions`
--

DROP TABLE IF EXISTS `project_submissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `project_submissions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `submission_code` varchar(50) NOT NULL,
  `anonymous_eval_code` varchar(40) NOT NULL,
  `event_id` int(11) unsigned NOT NULL,
  `round_id` int(11) unsigned NOT NULL,
  `team_id` int(11) unsigned DEFAULT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `project_title` varchar(220) NOT NULL,
  `project_description` text NOT NULL,
  `problem_statement` text DEFAULT NULL,
  `proposed_solution` text DEFAULT NULL,
  `github_repo_url` varchar(255) NOT NULL,
  `extra_repo_urls` text DEFAULT NULL,
  `latest_commit_hash` varchar(64) DEFAULT NULL,
  `current_version` int(11) NOT NULL DEFAULT 1,
  `status` enum('draft','submitted','locked','reopened','flagged','qualified','eliminated') NOT NULL DEFAULT 'submitted',
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `locked_at` datetime DEFAULT NULL,
  `reopened_by` int(11) unsigned DEFAULT NULL,
  `reopen_reason` text DEFAULT NULL,
  `reopened_at` datetime DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `submission_code` (`submission_code`),
  UNIQUE KEY `anonymous_eval_code` (`anonymous_eval_code`),
  KEY `project_submissions_round_id_foreign` (`round_id`),
  KEY `project_submissions_team_id_foreign` (`team_id`),
  KEY `project_submissions_user_id_foreign` (`user_id`),
  KEY `event_id_round_id` (`event_id`,`round_id`),
  KEY `github_repo_url` (`github_repo_url`),
  CONSTRAINT `project_submissions_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `project_submissions_round_id_foreign` FOREIGN KEY (`round_id`) REFERENCES `event_rounds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `project_submissions_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `project_submissions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `project_submissions`
--

LOCK TABLES `project_submissions` WRITE;
/*!40000 ALTER TABLE `project_submissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `project_submissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `project_topics`
--

DROP TABLE IF EXISTS `project_topics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `project_topics` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `domain` varchar(120) NOT NULL,
  `difficulty` enum('beginner','intermediate','advanced') NOT NULL DEFAULT 'intermediate',
  `description` text NOT NULL,
  `suggested_tech_stack` varchar(255) DEFAULT NULL,
  `is_assigned` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `project_topics_created_by_foreign` (`created_by`),
  KEY `event_id` (`event_id`),
  CONSTRAINT `project_topics_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `project_topics_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `project_topics`
--

LOCK TABLES `project_topics` WRITE;
/*!40000 ALTER TABLE `project_topics` DISABLE KEYS */;
/*!40000 ALTER TABLE `project_topics` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `published_results`
--

DROP TABLE IF EXISTS `published_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `published_results` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `submission_id` int(11) unsigned NOT NULL,
  `team_id` int(11) unsigned DEFAULT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `final_score` decimal(10,2) NOT NULL,
  `percentage` decimal(6,2) NOT NULL,
  `final_rank` int(11) NOT NULL,
  `award_category` enum('first','second','third','special','participant') NOT NULL DEFAULT 'participant',
  `round_breakdown_json` longtext DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_id_submission_id` (`event_id`,`submission_id`),
  KEY `published_results_submission_id_foreign` (`submission_id`),
  KEY `published_results_team_id_foreign` (`team_id`),
  KEY `published_results_user_id_foreign` (`user_id`),
  KEY `event_id_final_rank` (`event_id`,`final_rank`),
  CONSTRAINT `published_results_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `published_results_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `published_results_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `published_results_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `published_results`
--

LOCK TABLES `published_results` WRITE;
/*!40000 ALTER TABLE `published_results` DISABLE KEYS */;
/*!40000 ALTER TABLE `published_results` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `registrations`
--

DROP TABLE IF EXISTS `registrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `registrations` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `registration_code` varchar(50) NOT NULL,
  `event_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `team_id` int(11) unsigned DEFAULT NULL,
  `college_id` int(11) unsigned DEFAULT NULL,
  `registration_type` enum('individual','team') NOT NULL DEFAULT 'team',
  `kyc_status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `approval_status` enum('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `rejection_reason` text DEFAULT NULL,
  `approved_by` int(11) unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `event_login_username` varchar(80) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `registration_code` (`registration_code`),
  UNIQUE KEY `event_id_user_id` (`event_id`,`user_id`),
  KEY `registrations_user_id_foreign` (`user_id`),
  KEY `registrations_team_id_foreign` (`team_id`),
  KEY `registrations_college_id_foreign` (`college_id`),
  KEY `event_id_approval_status` (`event_id`,`approval_status`),
  CONSTRAINT `registrations_college_id_foreign` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `registrations_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `registrations_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `registrations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `registrations`
--

LOCK TABLES `registrations` WRITE;
/*!40000 ALTER TABLE `registrations` DISABLE KEYS */;
/*!40000 ALTER TABLE `registrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `repository_snapshots`
--

DROP TABLE IF EXISTS `repository_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `repository_snapshots` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) unsigned NOT NULL,
  `repo_url` varchar(255) NOT NULL,
  `recorded_commit_hash` varchar(64) DEFAULT NULL,
  `latest_checked_commit_hash` varchar(64) DEFAULT NULL,
  `commit_message` varchar(255) DEFAULT NULL,
  `commit_author` varchar(120) DEFAULT NULL,
  `commit_timestamp` datetime DEFAULT NULL,
  `check_method` enum('github_api','manual','participant_declared') NOT NULL DEFAULT 'participant_declared',
  `post_deadline_change_detected` tinyint(1) NOT NULL DEFAULT 0,
  `checked_by` int(11) unsigned DEFAULT NULL,
  `checked_at` datetime DEFAULT NULL,
  `raw_metadata` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `submission_id_post_deadline_change_detected` (`submission_id`,`post_deadline_change_detected`),
  CONSTRAINT `repository_snapshots_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `repository_snapshots`
--

LOCK TABLES `repository_snapshots` WRITE;
/*!40000 ALTER TABLE `repository_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `repository_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_approvals`
--

DROP TABLE IF EXISTS `result_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_approvals` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `round_id` int(11) unsigned DEFAULT NULL,
  `approval_status` enum('pending','approved','published','revoked') NOT NULL DEFAULT 'pending',
  `approved_by` int(11) unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `published_by` int(11) unsigned DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `result_approvals_round_id_foreign` (`round_id`),
  KEY `event_id_approval_status` (`event_id`,`approval_status`),
  CONSTRAINT `result_approvals_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `result_approvals_round_id_foreign` FOREIGN KEY (`round_id`) REFERENCES `event_rounds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_approvals`
--

LOCK TABLES `result_approvals` WRITE;
/*!40000 ALTER TABLE `result_approvals` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_approvals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_calculations`
--

DROP TABLE IF EXISTS `result_calculations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_calculations` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `round_id` int(11) unsigned DEFAULT NULL,
  `submission_id` int(11) unsigned NOT NULL,
  `team_id` int(11) unsigned DEFAULT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `judges_count` int(11) NOT NULL DEFAULT 0,
  `raw_total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `weighted_score` decimal(10,2) NOT NULL DEFAULT 0.00,
  `max_possible_score` decimal(10,2) NOT NULL DEFAULT 100.00,
  `percentage` decimal(6,2) NOT NULL DEFAULT 0.00,
  `rank_position` int(11) NOT NULL DEFAULT 0,
  `tie_group` int(11) DEFAULT NULL,
  `award_title` varchar(80) DEFAULT NULL,
  `is_qualified` tinyint(1) NOT NULL DEFAULT 1,
  `calculated_by` int(11) unsigned NOT NULL,
  `calculated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `result_calculations_round_id_foreign` (`round_id`),
  KEY `result_calculations_submission_id_foreign` (`submission_id`),
  KEY `result_calculations_team_id_foreign` (`team_id`),
  KEY `result_calculations_user_id_foreign` (`user_id`),
  KEY `event_id_round_id_rank_position` (`event_id`,`round_id`,`rank_position`),
  CONSTRAINT `result_calculations_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `result_calculations_round_id_foreign` FOREIGN KEY (`round_id`) REFERENCES `event_rounds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `result_calculations_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `result_calculations_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `result_calculations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_calculations`
--

LOCK TABLES `result_calculations` WRITE;
/*!40000 ALTER TABLE `result_calculations` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_calculations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_change_logs`
--

DROP TABLE IF EXISTS `result_change_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_change_logs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `round_id` int(11) unsigned DEFAULT NULL,
  `submission_id` int(11) unsigned DEFAULT NULL,
  `assignment_id` int(11) unsigned DEFAULT NULL,
  `criterion_id` int(11) unsigned DEFAULT NULL,
  `changed_by` int(11) unsigned NOT NULL,
  `change_type` enum('score_edit','evaluation_reopen','rank_override','result_approve','result_publish','result_recalculate') NOT NULL DEFAULT 'score_edit',
  `previous_marks` decimal(8,2) DEFAULT NULL,
  `updated_marks` decimal(8,2) DEFAULT NULL,
  `reason` text NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `result_change_logs_changed_by_foreign` (`changed_by`),
  KEY `event_id_created_at` (`event_id`,`created_at`),
  CONSTRAINT `result_change_logs_changed_by_foreign` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `result_change_logs_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_change_logs`
--

LOCK TABLES `result_change_logs` WRITE;
/*!40000 ALTER TABLE `result_change_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_change_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permissions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` int(11) unsigned NOT NULL,
  `permission_id` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_id_permission_id` (`role_id`,`permission_id`),
  KEY `role_permissions_permission_id_foreign` (`permission_id`),
  CONSTRAINT `role_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `role_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
INSERT INTO `role_permissions` VALUES (1,1,1,'2026-12-09 14:49:14'),(2,1,2,'2026-12-09 14:49:14'),(3,1,3,'2026-12-09 14:49:14'),(4,1,4,'2026-12-09 14:49:14'),(5,1,5,'2026-12-09 14:49:14'),(6,1,6,'2026-12-09 14:49:14'),(7,1,7,'2026-12-09 14:49:14'),(8,1,8,'2026-12-09 14:49:14'),(9,1,9,'2026-12-09 14:49:14'),(10,1,10,'2026-12-09 14:49:14'),(11,1,11,'2026-12-09 14:49:14'),(12,1,12,'2026-12-09 14:49:14'),(13,1,13,'2026-12-09 14:49:14'),(14,1,14,'2026-12-09 14:49:14'),(15,1,15,'2026-12-09 14:49:14'),(16,1,16,'2026-12-09 14:49:14'),(17,1,17,'2026-12-09 14:49:14'),(18,1,18,'2026-12-09 14:49:14'),(19,1,19,'2026-12-09 14:49:14'),(20,1,20,'2026-12-09 14:49:14'),(21,2,5,'2026-12-09 14:49:14'),(22,2,6,'2026-12-09 14:49:14'),(23,2,7,'2026-12-09 14:49:14'),(24,2,8,'2026-12-09 14:49:14'),(25,2,12,'2026-12-09 14:49:14'),(26,2,18,'2026-12-09 14:49:14'),(27,2,4,'2026-12-09 14:49:14'),(28,2,14,'2026-12-09 14:49:14'),(29,2,15,'2026-12-09 14:49:14'),(30,3,5,'2026-12-09 14:49:14'),(31,3,6,'2026-12-09 14:49:14'),(32,3,7,'2026-12-09 14:49:14'),(33,3,8,'2026-12-09 14:49:14'),(34,3,9,'2026-12-09 14:49:14'),(35,3,10,'2026-12-09 14:49:14'),(36,3,12,'2026-12-09 14:49:14'),(37,3,13,'2026-12-09 14:49:14'),(38,3,14,'2026-12-09 14:49:14'),(39,3,15,'2026-12-09 14:49:14'),(40,3,16,'2026-12-09 14:49:14'),(41,3,18,'2026-12-09 14:49:14'),(42,3,19,'2026-12-09 14:49:14'),(43,4,11,'2026-12-09 14:49:14'),(44,5,20,'2026-12-09 14:49:14'),(45,6,15,'2026-12-09 14:49:14');
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,'super_admin','Super Admin','Full platform governance, account control, expense categories, and audit logs','2026-12-09 14:49:14','2026-12-09 14:49:14'),(2,'college_president','College President','College-level event monitoring, approvals, expense oversight, and analytics','2026-12-09 14:49:14','2026-12-09 14:49:14'),(3,'teacher','Teacher / Coordinator','Create/manage events, rounds, rubrics, judges, submissions, labs, expenses, certificates, and results','2026-12-09 14:49:14','2026-12-09 14:49:14'),(4,'judge','Judge','Anonymous project evaluation per round and criterion with feedback','2026-12-09 14:49:14','2026-12-09 14:49:14'),(5,'student','Student / Participant','Register for events, manage teams, KYC, project submissions, passes, marks, and certificates','2026-12-09 14:49:14','2026-12-09 14:49:14'),(6,'verifier','Event Pass Verifier','Core committee / gate staff restricted to event-day QR pass verification and check-in','2026-12-09 14:49:14','2026-12-09 14:49:14');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `rubric_criteria`
--

DROP TABLE IF EXISTS `rubric_criteria`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rubric_criteria` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `rubric_id` int(11) unsigned NOT NULL,
  `criterion_name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `scoring_guideline` text DEFAULT NULL,
  `max_marks` decimal(8,2) NOT NULL,
  `weightage` decimal(5,2) NOT NULL DEFAULT 100.00,
  `sort_order` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `rubric_id` (`rubric_id`),
  CONSTRAINT `rubric_criteria_rubric_id_foreign` FOREIGN KEY (`rubric_id`) REFERENCES `evaluation_rubrics` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rubric_criteria`
--

LOCK TABLES `rubric_criteria` WRITE;
/*!40000 ALTER TABLE `rubric_criteria` DISABLE KEYS */;
/*!40000 ALTER TABLE `rubric_criteria` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `submission_files`
--

DROP TABLE IF EXISTS `submission_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `submission_files` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) unsigned NOT NULL,
  `version_number` int(11) NOT NULL DEFAULT 1,
  `file_type` enum('documentation','presentation','source_archive','supporting') NOT NULL DEFAULT 'documentation',
  `file_path` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `mime_type` varchar(120) DEFAULT NULL,
  `file_size` int(11) unsigned NOT NULL DEFAULT 0,
  `file_hash` varchar(64) NOT NULL,
  `uploaded_by` int(11) unsigned NOT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `submission_files_submission_id_foreign` (`submission_id`),
  KEY `submission_files_uploaded_by_foreign` (`uploaded_by`),
  KEY `file_hash` (`file_hash`),
  CONSTRAINT `submission_files_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `submission_files_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `submission_files`
--

LOCK TABLES `submission_files` WRITE;
/*!40000 ALTER TABLE `submission_files` DISABLE KEYS */;
/*!40000 ALTER TABLE `submission_files` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `submission_flags`
--

DROP TABLE IF EXISTS `submission_flags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `submission_flags` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) unsigned NOT NULL,
  `flag_type` enum('duplicate','post_deadline_commit','late_attempt','rule_violation') NOT NULL DEFAULT 'duplicate',
  `severity` enum('low','medium','high') NOT NULL DEFAULT 'medium',
  `description` text NOT NULL,
  `status` enum('open','resolved','dismissed') NOT NULL DEFAULT 'open',
  `flagged_by` int(11) unsigned DEFAULT NULL,
  `resolved_by` int(11) unsigned DEFAULT NULL,
  `resolution_notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `submission_id_status` (`submission_id`,`status`),
  CONSTRAINT `submission_flags_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `submission_flags`
--

LOCK TABLES `submission_flags` WRITE;
/*!40000 ALTER TABLE `submission_flags` DISABLE KEYS */;
/*!40000 ALTER TABLE `submission_flags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `submission_versions`
--

DROP TABLE IF EXISTS `submission_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `submission_versions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) unsigned NOT NULL,
  `version_number` int(11) NOT NULL,
  `project_title` varchar(220) NOT NULL,
  `project_description` text NOT NULL,
  `problem_statement` text DEFAULT NULL,
  `proposed_solution` text DEFAULT NULL,
  `github_repo_url` varchar(255) NOT NULL,
  `commit_hash` varchar(64) DEFAULT NULL,
  `snapshot_json` longtext DEFAULT NULL,
  `submitted_by` int(11) unsigned NOT NULL,
  `change_notes` varchar(255) DEFAULT NULL,
  `is_post_deadline` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `submission_id_version_number` (`submission_id`,`version_number`),
  KEY `submission_versions_submitted_by_foreign` (`submitted_by`),
  CONSTRAINT `submission_versions_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `project_submissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `submission_versions_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `submission_versions`
--

LOCK TABLES `submission_versions` WRITE;
/*!40000 ALTER TABLE `submission_versions` DISABLE KEYS */;
/*!40000 ALTER TABLE `submission_versions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_type` enum('string','int','bool','json') NOT NULL DEFAULT 'string',
  `description` varchar(255) DEFAULT NULL,
  `updated_by` int(11) unsigned DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES (1,'platform_name','Drishya EventOS','string','Platform display title',NULL,'2026-12-09 14:49:14'),(2,'inactivity_timeout_minutes','30','int','Auto-logout inactivity timeout in minutes',NULL,'2026-12-09 14:49:14'),(3,'max_login_attempts','5','int','Failed login attempts before temporary rate limit',NULL,'2026-12-09 14:49:14'),(4,'smtp_enabled','0','bool','Enable optional SMTP email dispatch',NULL,'2026-12-09 14:49:14'),(5,'allow_student_self_register','1','bool','Allow students to self-register accounts',NULL,'2026-12-09 14:49:14'),(6,'organization_tagline','Transforming Business Digitally','string','Organization tagline for certificates and reports',NULL,'2026-12-09 14:49:14');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `team_members`
--

DROP TABLE IF EXISTS `team_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `team_members` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `team_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `role_in_team` enum('leader','member') NOT NULL DEFAULT 'member',
  `joined_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `team_id_user_id` (`team_id`,`user_id`),
  KEY `team_members_user_id_foreign` (`user_id`),
  CONSTRAINT `team_members_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `team_members_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `team_members`
--

LOCK TABLES `team_members` WRITE;
/*!40000 ALTER TABLE `team_members` DISABLE KEYS */;
/*!40000 ALTER TABLE `team_members` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `teams`
--

DROP TABLE IF EXISTS `teams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `teams` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `team_code` varchar(40) NOT NULL,
  `team_name` varchar(150) NOT NULL,
  `leader_user_id` int(11) unsigned NOT NULL,
  `group_login_code` varchar(80) DEFAULT NULL,
  `topic_id` int(11) unsigned DEFAULT NULL,
  `status` enum('forming','submitted','approved','disqualified') NOT NULL DEFAULT 'forming',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `team_code` (`team_code`),
  KEY `teams_leader_user_id_foreign` (`leader_user_id`),
  KEY `teams_topic_id_foreign` (`topic_id`),
  KEY `event_id_leader_user_id` (`event_id`,`leader_user_id`),
  CONSTRAINT `teams_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `teams_leader_user_id_foreign` FOREIGN KEY (`leader_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `teams_topic_id_foreign` FOREIGN KEY (`topic_id`) REFERENCES `project_topics` (`id`) ON DELETE CASCADE ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `teams`
--

LOCK TABLES `teams` WRITE;
/*!40000 ALTER TABLE `teams` DISABLE KEYS */;
/*!40000 ALTER TABLE `teams` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_roles`
--

DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_roles` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `role_id` int(11) unsigned NOT NULL,
  `assigned_by` int(11) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id_role_id` (`user_id`,`role_id`),
  KEY `user_roles_role_id_foreign` (`role_id`),
  CONSTRAINT `user_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `user_roles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_roles`
--

LOCK TABLES `user_roles` WRITE;
/*!40000 ALTER TABLE `user_roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_sessions`
--

DROP TABLE IF EXISTS `user_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_sessions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `session_id` varchar(128) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `last_activity_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `is_revoked` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `session_id` (`session_id`),
  KEY `user_id_is_revoked` (`user_id`,`is_revoked`),
  CONSTRAINT `user_sessions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_sessions`
--

LOCK TABLES `user_sessions` WRITE;
/*!40000 ALTER TABLE `user_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `college_id` int(11) unsigned DEFAULT NULL,
  `role_id` int(11) unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `username` varchar(80) DEFAULT NULL,
  `google_id` varchar(120) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `avatar_path` varchar(255) DEFAULT NULL,
  `department` varchar(120) DEFAULT NULL,
  `academic_year` varchar(40) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `email_verified_at` datetime DEFAULT NULL,
  `email_otp_hash` varchar(128) DEFAULT NULL,
  `email_otp_expires_at` datetime DEFAULT NULL,
  `email_otp_attempts` int(11) DEFAULT 0,
  `last_login_at` datetime DEFAULT NULL,
  `last_activity_at` datetime DEFAULT NULL,
  `password_reset_token` varchar(128) DEFAULT NULL,
  `password_reset_expires_at` datetime DEFAULT NULL,
  `created_by` int(11) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `username` (`username`),
  KEY `role_id_is_active` (`role_id`,`is_active`),
  KEY `college_id` (`college_id`),
  CONSTRAINT `users_college_id_foreign` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `users_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `verification_staff_permissions`
--

DROP TABLE IF EXISTS `verification_staff_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `verification_staff_permissions` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(11) unsigned NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `staff_role` enum('core_committee','verification_staff','teacher') NOT NULL DEFAULT 'verification_staff',
  `can_scan` tinyint(1) NOT NULL DEFAULT 1,
  `can_manual_checkin` tinyint(1) NOT NULL DEFAULT 1,
  `granted_by` int(11) unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_id_user_id` (`event_id`,`user_id`),
  KEY `verification_staff_permissions_user_id_foreign` (`user_id`),
  CONSTRAINT `verification_staff_permissions_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `verification_staff_permissions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `verification_staff_permissions`
--

LOCK TABLES `verification_staff_permissions` WRITE;
/*!40000 ALTER TABLE `verification_staff_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `verification_staff_permissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-09 21:40:22
