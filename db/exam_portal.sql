-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2026 at 08:53 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `exam_portal`
--

-- --------------------------------------------------------

--
-- Table structure for table `course_master`
--

CREATE TABLE `course_master` (
  `course_code` varchar(5) NOT NULL COMMENT '3Digit course code like - 001–... upto  N digit',
  `course_domain` varchar(50) NOT NULL,
  `course_name` varchar(200) NOT NULL,
  `course_type` varchar(30) DEFAULT NULL,
  `duration` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Total course hours e.g. 300',
  `theory` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'No. of theory papers',
  `practical` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'No. of practical papers',
  `abr` varchar(25) NOT NULL,
  `course_url` varchar(255) NOT NULL,
  `is_active` int(2) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` varchar(20) NOT NULL DEFAULT 'GS123',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `course_master`
--

INSERT INTO `course_master` (`course_code`, `course_domain`, `course_name`, `course_type`, `duration`, `theory`, `practical`, `abr`, `course_url`, `is_active`, `created_at`, `created_by`, `updated_at`) VALUES
('001', 'IT', 'O level (IT)', 'NSQF-4', 540, 0, 0, '', 'https://nqr.gov.in/qualification/document/Information%20Booklet%20cum%20Syllabus%20-O%20Level%20%27IT%27.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('002', 'IT', 'A Level', 'NSQF-5', 1620, 0, 0, '', 'https://www.nielit.gov.in/Fileviewer?fileId=BwQVH9snj4g5A0GkOCoF4Q==', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('003', 'IT', 'Scientific Assistant in Data Science for Life Sciences', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('004', 'IT', 'Multiomics Data Analyst', 'NSQF-5.5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf\', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('005', 'IT', 'ITeS BPO Executive - Voice', 'NSQF-3', 330, 0, 0, '', 'https://nqr.gov.in/qualification/document/Annexure-A_ModelCurriculum_ITeS_BPO%20Executive%20-%20Voice.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('006', 'IT', 'Multimedia Development Associate', 'NSQF-5', 660, 0, 0, '', 'https://nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('007', 'IT', 'Cyber Security and Social Media Analyst', 'NSQF-5', 660, 0, 0, '', 'https://nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('008', 'IT', 'Full Stack Development Associate', 'NSQF-5.5', 900, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('009', 'IT', 'Computer Application Accounting and Publishing Assistant', 'NSQF-3', 390, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('010', 'IT', 'Office Automation and IT Assistant', 'NSQF-3', 330, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('011', 'IT', 'Computer Applications Associate', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('012', 'IT', 'Data Science Specialist', 'NSQF-6', 1050, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('013', 'IT', 'Cloud Computing Expert', 'NSQF-6', 1050, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('014', 'IT', 'Information Security Assistant (O-Level Cyber Security)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('015', 'IT', 'Cloud Computing Assistant Developer (O-Level Cloud Computing)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('016', 'IT', 'Blockchain Assistant (O-Level Blockchain)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('017', 'IT', 'Robotic Process Automation Assistant (O- Level RPA)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('018', 'IT', 'UI/UX Assistant Designer (O- Level \'Multimedia\')', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('019', 'IT', 'AI Development Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('020', 'IT', 'IT Application Engineer (B-Level IT)', 'NSQF-6', 1800, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('021', 'IT', 'AI Assistant Developer (O-Level AI) ', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('022', 'IT', 'Drone AI Systems and Security Associate ', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('023', 'IT', 'Artificial Intelligence Assistant', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('024', 'IT', 'Artificial Intelligence Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('025', 'IT', 'Artificial Intelligence Application Developer', 'NSQF-6', 1050, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('026', 'IT', 'Cyber Security Assistant', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('027', 'IT', 'Junior Cyber Security Associate', 'NSQF-4.5', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('028', 'IT', 'Cyber Security Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('029', 'IT', 'Data Analysis Assistant', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('030', 'IT', 'Data Analysis Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('031', 'IT', 'Junior Data Analyst', 'NSQF-4.5', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('032', 'IT', 'Cloud Computing Assistant', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('033', 'IT', 'Junior Cloud Computing Associate', 'NSQF-4.5', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('034', 'IT', 'Cloud Computing Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('035', 'IT', 'Office Automation, Accounting and Publishing Assistant', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('036', 'IT', 'Cyber Secured Web Development Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('037', 'IT', 'Computer Applications and Business Accounting Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('038', 'IT', 'Course on Computer Concepts (CCC)', 'NSQF-3', 80, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('039', 'IT', 'Cloud Computing with AWS and Azure', 'NSQF-5', 120, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('040', 'IT', 'Google Cloud Platform (GCP) Essentials', 'NSQF-5', 100, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('041', 'IT', 'Informatica Cloud Essentials', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('042', 'IT', 'Data Analysis with Python and SQL', 'NSQF-5', 120, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('043', 'IT', 'Essentials of Data Warehousing', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('044', 'IT', 'Essentials of Big Data', 'NSQF-5', 100, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('045', 'IT', 'Cyber Security for Cloud Infrastructure', 'NSQF-5', 100, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('046', 'IT', 'Vulnerability Assessment and Penetration Testing and IAM Essentials ', 'NSQF-5', 120, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('047', 'IT', 'New Technologies Introduction', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('048', 'IT', 'Risk Control and Internal Audit - IT', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('049', 'IT', 'IT Professional Skills', 'NSQF-4', 80, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('050', 'IT', 'Fundamentals of Data Annotation using Python', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('051', 'IT', 'Fundamentals of Data Curation using Python', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('052', 'IT', 'Foundation of Artificial Intelligence Technology', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('053', 'IT', 'Foundation of Data Science and Analytics', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('054', 'IT', 'Essentials of AI (Upskilling)', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('055', 'IT', 'Essentials of Cloud Computing and Virtualisation (Upskilling)', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('056', 'IT', 'Essentials of Data Encryption and Cryptographic Security', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('057', 'IT', 'Essentials of Network Security Measures', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('058', 'IT', 'Fundamentals of Information Security', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('059', 'IT', 'Concepts of Artificial Intelligence Technology', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('060', 'IT', 'Introduction to Computer Vision', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('061', 'IT', 'Introduction to Generative and Agentic AI Concepts', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('062', 'IT', 'Foundations of Machine Learning', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('063', 'IT', 'Foundations of Natural Language Processing', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('064', 'IT', 'Essentials of Data Entry and Office Automation', 'NSQF-3', 135, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('065', 'IT', 'Foundation in ITES BPO', 'NSQF-3', 135, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('066', 'IT', 'Foundation in Financial Accounting with Tally Prime', 'NSQF-3', 135, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('067', 'IT', 'Fundamentals of Blockchain Development', 'NSQF-4', 135, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('068', 'IT', 'Essentials of Android App Development', 'NSQF-4', 135, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('069', 'IT', 'Essentials of Digital Pedagogy for School Teachers', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('070', 'IT', 'Essentials of AR/VR in Assistive Technology ', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('071', 'IT', 'Basics of Python Programming', 'NSQF-3', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('072', 'IT', 'Overview of AI Technology', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('073', 'IT', 'Overview of Data Science', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('074', 'IT', 'Basics of Artificial Intelligence & Data Science', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('075', 'IT', 'Introduction to Data Annotation', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('076', 'IT', 'Basics of Text Annotation', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('077', 'IT', 'Basics of Image & Video Annotation', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('078', 'IT', 'Basics of Audio Annotation', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('079', 'IT', 'Emerging trends in AI-Assisted Annotation and Best Practices', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('080', 'IT', 'Application of Data Annotation in Agriculture', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('081', 'IT', 'Application of Data Annotation in Education', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('082', 'IT', 'Application of Data Annotation in Healthcare', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('083', 'IT', 'Application of Data Annotation in Manufacturing', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('084', 'IT', 'Introduction to Data Curation', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('085', 'IT', 'Introduction to Data Collection & Acquisition Methods', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('086', 'IT', 'Introduction to Data Integration, Storage and Visualization', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('087', 'IT', 'Introduction to Data Quality and Governance', 'NSQF-3', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('088', 'IT', 'Basics of Data Management Techniques', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('089', 'IT', 'Application of Data Curation in Agriculture', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('090', 'IT', 'Application of Data Curation in Education', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('091', 'IT', 'Application of Data Curation in Healthcare', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('092', 'IT', 'Application of Data Curation in Manufacturing', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('093', 'IT', 'Machine Learning Fundamentals', 'NSQF-4', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('094', 'IT', 'Introduction to Deep Learning', 'NSQF-4', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('095', 'IT', 'Fundamentals of Natural Language Processing (NLP)', 'NSQF-4', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('096', 'IT', 'Basics of Computer Vision', 'NSQF-4', 45, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('097', 'IT', 'Fundamentals of R Programming', 'NSQF-3', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('098', 'IT', 'Introduction to Data Analysis Concepts and Techniques', 'NSQF-3', 30, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('201', 'ELEC', 'Installation & Repair Assistant (Consumer Electronics)', 'NSQF-3', 300, 0, 0, '', 'https://nqr.gov.in/qualification/document/211_Installation_%20Repair_Assistant_Consu.Electronics_O_Nielit_10.21_V1.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('202', 'ELEC', 'Product Assembly Assistant(Solar-LED)', 'NSQF-3', 300, 0, 0, '', 'https://nqr.gov.in/qualification/document/088_O_NiElit_Elec_2019_9.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('203', 'ELEC', 'Biomedical Equipment Maintenance Assistant', 'NSQF-4', 450, 0, 0, '', 'https://nqr.gov.in/qualification/document/174_BiomedicalEquipmentMaintenanceAssistant_O_NIELIT_12.20_V1.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('204', 'ELEC', 'Embedded System Junior Developer (O-Level \'Embedded System Design)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('205', 'ELEC', 'Embedded System Developer (A Level \'Embedded System Design\')', 'NSQF-5', 1620, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('206', 'ELEC', 'Chip Design Associate (O-Level \'Chip Design\')', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('207', 'ELEC', 'Junior Chip Designer (A-Level \'Chip Design\')', 'NSQF-5', 1620, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('208', 'ELEC', 'Repair and Maintenance Assistant “Smart Phones”', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('209', 'ELEC', 'Drone Application Developer', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('210', 'ELEC', 'Solar Panel Installation and Maintenance Technician (O-Level Solar Power Electronics)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('211', 'ELEC', 'Printed Circuit Board Technician', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('212', 'ELEC', 'Assistant Computer Technician', 'NSQF-3', 330, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('213', 'ELEC', 'Computer Hardware Maintenance Technician (O-Level Computer Hardware)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('214', 'ELEC', 'Electric Vehicle Systems Operations & Maintenance (O-Level EV)', 'NSQF-4', 540, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('215', 'ELEC', 'Embedded & SoC Designer', 'NSQF-6', 720, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('216', 'ELEC', 'CAD Associate Designer ', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('217', 'ELEC', 'Internet of Things (IoT) Assistant', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('218', 'ELEC', 'Internet of Things (IoT) Associate', 'NSQF-5', 660, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('219', 'ELEC', 'Internet of Things (IoT) Developer', 'NSQF-6', 1050, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('220', 'ELEC', '3D Printing: Design and Development Fundamentals', 'NSQF-4', 450, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('221', 'ELEC', 'Introduction to IoT Application Development for Agriculture', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('222', 'ELEC', 'Introduction to IoT Application Development for Building Security', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('223', 'ELEC', 'Introduction to IoT Application Development for Smart City', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('224', 'ELEC', 'Introduction to Cloud Based Robotics Solutions Development', 'NSQF-5', 120, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('225', 'ELEC', 'Fundamentals of Quantum Computing', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('226', 'ELEC', 'Fundamentals of Embedded C programming', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('227', 'ELEC', 'Fundamentals of Microcontroller architecture (ARM), programming and interfacing', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('228', 'ELEC', 'Fundamentals of sensing and actuation in Embedded Systems', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('229', 'ELEC', 'Basics of Embedded Linux Internals', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('230', 'ELEC', 'Essentials of Real Time Operating Systems for Embedded Application', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('231', 'ELEC', 'Basics of Embedded Communication Protocols', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('232', 'ELEC', 'Fundamentals of Wireless Sensor networks', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('233', 'ELEC', 'Fundamentals of Linux Device Driver Development', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('234', 'ELEC', 'Essentials of IoT Application Development', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('235', 'ELEC', 'Essentials of Scripting language for embedded applications', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('236', 'ELEC', 'Fundamentals of Embedded Product Design', 'NSQF-5', 120, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('237', 'ELEC', 'Essentials of AI for Embedded Application', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('238', 'ELEC', 'Essentials of Embedded System for Automotive Electronics', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('239', 'ELEC', 'Essentials of Embedded System for Medical Electronics', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('240', 'ELEC', 'Essentials of Embedded Security', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('241', 'ELEC', 'Fundamentals of VLSI Design', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('242', 'ELEC', 'Essentials of RTL Coding for Synthesis', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('243', 'ELEC', 'Essentials of VLSI circuits timing analysis', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('244', 'ELEC', 'Fundamentals of FPGA Architecture and programming', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('245', 'ELEC', 'Fundamentals of VLSI Verification', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('246', 'ELEC', 'Essentials of System Verilog and UVM based Verification', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('247', 'ELEC', 'Fundamentals of Design for testability for VLSI Circuits', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('248', 'ELEC', 'Fundamentals of VLSI Physical Design and Verification', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('249', 'ELEC', 'Fundamentals of Analog VLSI Design', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('250', 'ELEC', 'Essentials of High-level synthesis programming and Accelerator design', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('251', 'ELEC', 'Essentials of Python for RTL Verification', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('252', 'ELEC', 'Essentials of SoC Design for Verification', 'NSQF-5', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('253', 'ELEC', 'Essentials of Semiconductor Fabrication Technology', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('254', 'ELEC', 'Fundamentals of Process Technology and Integration in Semiconductor Fabrication', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('255', 'ELEC', 'Fundamentals of Cleanroom Operations and Safety', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('256', 'ELEC', 'Fundamentals of Photolithography and Mask Making', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('257', 'ELEC', 'Fundamentals of Etching Techniques', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('258', 'ELEC', 'Fundamentals of Thin Film Technology', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('259', 'ELEC', 'Essentials of Device Characterization and Testing', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('260', 'ELEC', 'Essentials of Process Equipment Maintenance and Troubleshooting', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('261', 'ELEC', 'Fundamentals of Design for Manufacturability (DFM)', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('262', 'ELEC', 'Essentials of Semiconductors Assembly Test Marking and Packaging', 'NSQF-4', 90, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('263', 'ELEC', 'Essentials of Supply Chain and Materials Management for Semiconductor Fab', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('264', 'ELEC', 'Essentials of Automation and Process Control in Semiconductor Manufacturing', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('265', 'ELEC', 'Essentials of Semiconductor Production and Quality', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('266', 'ELEC', 'Essentials of New Product Introduction (NPI) in Semiconductor Manufacturing', 'NSQF-5', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('267', 'ELEC', 'Essentials of Optical Fiber Communication', 'NSQF-5', 120, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('268', 'ELEC', 'Fundamentals of Internet of Things', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('269', 'ELEC', 'Operation of Cloud Based Industry Robotic Arm', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('270', 'ELEC', 'Fundamentals of MATLAB Programming for Digital Signal Processing', 'NSQF-4', 60, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('271', 'ELEC', 'Foundation in Embedded Systems for Programmable System-On-Chip (PSOC)', 'NSQF-3', 135, 0, 0, '', 'https://www.nqr.gov.in/qualification/document/Annexure-A_%20Model%20Curriculum.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('272', 'ELEC', 'Embedded System with IoT', 'NSQF-5', 120, 0, 0, '', 'Will be Uploaded soon', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('273', 'ELEC', 'Automotive Electronics using Multicore Hardware Platform', 'NSQF-5', 120, 0, 0, '', 'Will be Uploaded soon', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('274', 'ELEC', 'RTOS for Embedded & Automotive Applications', 'NSQF-6', 120, 0, 0, '', 'Will be Uploaded soon', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('275', 'ELEC', 'Embedded Programmable System-On-Chip (PSOC) for Beginners', 'NSQF-3.5', 7, 0, 0, '', '../others/nsqf_it/ELEC/Embedded Programmable System-On-Chip (PSOC) for Beginners.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13'),
('276', 'ELEC', 'Automotive Electronics Fundamentals', 'NSQF-3.5', 7, 0, 0, '', '../others/nsqf_it/ELEC/Automotive Electronics Fundamentals.pdf', 1, '2026-11-11 19:25:13', 'GS123', '2026-11-11 19:25:13');

-- --------------------------------------------------------

--
-- Table structure for table `district_master`
--

CREATE TABLE `district_master` (
  `dist_code` varchar(5) NOT NULL,
  `district_name` varchar(100) NOT NULL,
  `status` int(3) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` varchar(20) NOT NULL DEFAULT 'GS123'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `district_master`
--

INSERT INTO `district_master` (`dist_code`, `district_name`, `status`, `created_at`, `created_by`) VALUES
('01', 'Alipurduar', 1, '2026-11-12 12:43:37', 'GS123'),
('02', 'Bankura', 1, '2026-11-12 12:43:37', 'GS123'),
('03', 'Paschim Bardhaman', 1, '2026-11-12 12:43:37', 'GS123'),
('04', 'Purba Bardhaman', 1, '2026-11-12 12:43:37', 'GS123'),
('05', 'Birbhum', 1, '2026-11-12 12:43:37', 'GS123'),
('06', 'Cooch Behar', 1, '2026-11-12 12:43:37', 'GS123'),
('07', 'Darjeeling', 1, '2026-11-12 12:43:37', 'GS123'),
('08', 'Uttar Dinajpur', 1, '2026-11-12 12:43:37', 'GS123'),
('09', 'Dakshin Dinajpur', 1, '2026-11-12 12:43:37', 'GS123'),
('10', 'Hooghly', 1, '2026-11-12 12:43:37', 'GS123'),
('11', 'Howrah', 1, '2026-11-12 12:43:37', 'GS123'),
('12', 'Jalpaiguri', 1, '2026-11-12 12:43:37', 'GS123'),
('13', 'Jhargram', 1, '2026-11-12 12:43:37', 'GS123'),
('14', 'Kolkata', 1, '2026-11-12 12:43:37', 'GS123'),
('15', 'Kalimpong', 1, '2026-11-12 12:43:37', 'GS123'),
('16', 'Malda', 1, '2026-11-12 12:43:37', 'GS123'),
('17', 'Paschim Medinipur', 1, '2026-11-12 12:43:37', 'GS123'),
('18', 'Purba Medinipur', 1, '2026-11-12 12:43:37', 'GS123'),
('19', 'Murshidabad', 1, '2026-11-12 12:43:37', 'GS123'),
('20', 'Nadia', 1, '2026-11-12 12:43:37', 'GS123'),
('21', 'North 24 Parganas', 1, '2026-11-12 12:43:37', 'GS123'),
('22', 'South 24 Parganas', 1, '2026-11-12 12:43:37', 'GS123'),
('23', 'Purulia', 1, '2026-11-12 12:43:37', 'GS123'),
('24', 'Bardhaman', 1, '2026-11-12 12:43:37', 'GS123');

-- --------------------------------------------------------

--
-- Table structure for table `mobilizer`
--

CREATE TABLE `mobilizer` (
  `mobcode` varchar(5) NOT NULL COMMENT '01–... upto N digit',
  `pro_name` varchar(50) NOT NULL,
  `orgname` varchar(50) DEFAULT NULL,
  `phone1` varchar(15) DEFAULT NULL,
  `phone2` varchar(15) DEFAULT NULL,
  `email` varchar(50) DEFAULT NULL,
  `adr_id` int(11) DEFAULT NULL,
  `is_active` int(3) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` varchar(20) NOT NULL DEFAULT 'GS123',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `mobilizer`
--

INSERT INTO `mobilizer` (`mobcode`, `pro_name`, `orgname`, `phone1`, `phone2`, `email`, `adr_id`, `is_active`, `created_at`, `created_by`, `updated_at`) VALUES
('01', 'Nielit Admin', 'NIELIT KOLKATA', '9477301644', '03324146054', 'rashmimv@nielit.gov.in', 1, 1, '2026-11-28 13:08:48', 'GS123', '2026-11-28 13:08:48'),
('02', 'Moon Enterprise', 'Pratyusha Mondal', '7044236739', '7044236739', 'moon23enterprise@gmail.com', 2, 1, '2026-11-28 13:08:48', 'GS123', '2026-11-28 13:08:48'),
('03', 'BG INFOTECH', 'Amal Das', '9434996748', '9735325297', 'bginfotech2007@gmail.com', 3, 1, '2026-11-28 13:08:48', 'GS123', '2026-11-28 13:08:48'),
('04', 'STEPWELL', 'Biswarup Sardar', '07583938885', '07583938885', 'biswarup.help@gmail.com', 4, 1, '2026-11-28 13:08:48', 'GS123', '2026-11-28 13:08:48'),
('01', 'GS123', 'Nielit Admin', '9477301644', '03324146054', 'dir-kolkata@nielit.gov.in', 1, 1, '2026-12-02 13:41:51', 'GS123', '2026-12-02 13:41:51'),
('01', 'Sh. Goutam Saha', 'Nielit Admin', '9477301644', '03324146054', 'dir-kolkata@nielit.gov.in', 1, 1, '2026-12-02 13:41:51', 'GS123', '2026-12-02 13:41:51'),
('01', 'Saikat Sengupta', 'Nielit Admin', '9477301644', '03324146054', 'rccsaikat@gmail.com', 1, 1, '2026-12-02 13:41:51', 'GS123', '2026-12-02 13:41:51');

-- --------------------------------------------------------

--
-- Table structure for table `mobilizer_course_master`
--

CREATE TABLE `mobilizer_course_master` (
  `mobcode` varchar(5) NOT NULL,
  `course_code` varchar(5) NOT NULL,
  `regn_by` varchar(20) NOT NULL DEFAULT 'GS123',
  `Regn_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `update_by` varchar(20) DEFAULT 'GS123',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `status` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `mobilizer_course_master`
--

INSERT INTO `mobilizer_course_master` (`mobcode`, `course_code`, `regn_by`, `Regn_at`, `update_by`, `updated_at`, `status`) VALUES
('03', '025', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('03', '037', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('03', '035', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('03', '035', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('03', '024', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('03', '064', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('03', '053', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('03', '009', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('04', '052', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('04', '025', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('04', '064', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('04', '027', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('04', '050', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('04', '009', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '052', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '037', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '035', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '024', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '064', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '028', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '050', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '053', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '009', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1),
('02', '033', 'GS123', '2026-11-30 04:32:16', 'GS123', '2026-11-30 04:32:16', 1);

-- --------------------------------------------------------

--
-- Table structure for table `mob_addr`
--

CREATE TABLE `mob_addr` (
  `adr_id` int(11) NOT NULL,
  `address_line1` varchar(50) NOT NULL,
  `address_line2` varchar(50) DEFAULT NULL,
  `city` varchar(30) DEFAULT NULL,
  `po` varchar(50) NOT NULL,
  `ps` varchar(50) NOT NULL,
  `state` varchar(25) DEFAULT 'West Bengal',
  `dist_code` varchar(5) NOT NULL,
  `pincode` varchar(10) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `mob_addr`
--

INSERT INTO `mob_addr` (`adr_id`, `address_line1`, `address_line2`, `city`, `po`, `ps`, `state`, `dist_code`, `pincode`, `created_at`) VALUES
(1, 'NIELIT', 'Jadavpur University Campus', 'Kolkata', 'Jadavpur', 'Thana', 'West Bengal', '14', '700032', '2026-12-03 10:44:58'),
(2, 'Moon Enterprise', 'Beliadanga', 'Joynagar', 'Dakshin Barasat', 'Joynagar', 'West Bengal', '22', '743372', '2026-12-03 10:44:58'),
(3, 'BG INFOTECH', 'KAKDIHI', 'MECHEDA', 'MECHEDA', 'KOLAGHAT', 'West Bengal', '18', '721137', '2026-12-03 10:44:58'),
(4, 'Stepwell', '778 Canning Road', '.- Baruipur, Palpara, W.N 16', 'Baruipur', 'Baruipur', 'West Bengal', '22', '700144', '2026-12-03 10:44:58');

-- --------------------------------------------------------

--
-- Table structure for table `userinfo`
--

CREATE TABLE `userinfo` (
  `username` varchar(35) NOT NULL,
  `name` varchar(255) NOT NULL,
  `mobcode` varchar(5) NOT NULL,
  `password` varchar(50) NOT NULL DEFAULT '123',
  `usercode` varchar(5) NOT NULL,
  `regby` varchar(35) NOT NULL DEFAULT 'GS123',
  `regtime` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `userinfo`
--

INSERT INTO `userinfo` (`username`, `name`, `mobcode`, `password`, `usercode`, `regby`, `regtime`) VALUES
('GS123', 'Goutam Saha (Admin)', '01', '123', '01', 'GS123', '2026-12-02 08:14:52'),
('goutam', 'Sh. Goutam Saha', '01', 'Goutam@123', '01', 'GS123', '2026-12-02 08:14:52'),
('rashmi', 'Mrs. Rashmi Mandal (Vijayvergiya)', '01', 'Rashmi@123', '02', 'GS123', '2026-12-02 08:14:52'),
('saikat', 'Saikat Sengupta', '01', 'Saikat@123', '01', 'GS123', '2026-12-02 08:14:52'),
('amal', 'Amal Das', '03', '123', '02', 'GS123', '2026-12-02 08:14:52'),
('pratyusha', 'Pratyusha Mondal', '02', '123', '02', 'GS123', '2026-12-02 08:14:52'),
('biswarup', 'Biswarup Sardar', '04', '123', '02', 'GS123', '2026-12-02 08:14:52');

-- --------------------------------------------------------

--
-- Table structure for table `user_master`
--

CREATE TABLE `user_master` (
  `usertype` varchar(35) NOT NULL,
  `usercode` varchar(5) NOT NULL,
  `autoapr` int(4) NOT NULL,
  `userstatus` int(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_master`
--

INSERT INTO `user_master` (`usertype`, `usercode`, `autoapr`, `userstatus`) VALUES
('Admin', '01', 1, 1),
('Institute', '02', 0, 1),
('Employee', '03', 0, 1),
('All', '00', 0, 0),
('Student', '4', 0, 0);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `mobilizer`
--
ALTER TABLE `mobilizer`
  ADD KEY `adr_id` (`adr_id`);

--
-- Indexes for table `mob_addr`
--
ALTER TABLE `mob_addr`
  ADD PRIMARY KEY (`adr_id`);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `mobilizer`
--
ALTER TABLE `mobilizer`
  ADD CONSTRAINT `mobilizer_ibfk_1` FOREIGN KEY (`adr_id`) REFERENCES `mob_addr` (`adr_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
