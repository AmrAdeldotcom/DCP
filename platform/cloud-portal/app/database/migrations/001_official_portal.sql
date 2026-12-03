CREATE TABLE IF NOT EXISTS cloud_schema_migrations (
  migration_id VARCHAR(120) PRIMARY KEY,
  checksum CHAR(64) NOT NULL,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cloud_user_roles (
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('owner_admin','admin','support','user') NOT NULL DEFAULT 'user',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(user_id),
  INDEX(role),
  CONSTRAINT fk_cloud_user_roles_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cloud_site_settings (
  setting_key VARCHAR(120) PRIMARY KEY,
  setting_value LONGTEXT NOT NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX(is_public),
  CONSTRAINT fk_cloud_site_settings_user FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cloud_site_pages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  page_key VARCHAR(80) NOT NULL UNIQUE,
  slug VARCHAR(120) NOT NULL UNIQUE,
  title_ar VARCHAR(190) NOT NULL DEFAULT '',
  title_en VARCHAR(190) NOT NULL DEFAULT '',
  content_ar MEDIUMTEXT NOT NULL,
  content_en MEDIUMTEXT NOT NULL,
  meta_description_ar VARCHAR(320) NOT NULL DEFAULT '',
  meta_description_en VARCHAR(320) NOT NULL DEFAULT '',
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  sort_order INT NOT NULL DEFAULT 0,
  updated_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX(status,sort_order),
  CONSTRAINT fk_cloud_site_pages_user FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cloud_site_navigation (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nav_key VARCHAR(40) NOT NULL DEFAULT 'main',
  item_key VARCHAR(80) NOT NULL,
  label_ar VARCHAR(120) NOT NULL,
  label_en VARCHAR(120) NOT NULL,
  url VARCHAR(500) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  visibility ENUM('public','authenticated','admin') NOT NULL DEFAULT 'public',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cloud_navigation(nav_key,item_key),
  INDEX(nav_key,is_active,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cloud_operations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  device_id CHAR(36) NULL,
  operation_code VARCHAR(120) NOT NULL,
  source ENUM('web','device_api','mcp','agent_portal','system') NOT NULL DEFAULT 'system',
  status SMALLINT UNSIGNED NOT NULL DEFAULT 200,
  duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
  request_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id,created_at),
  INDEX(device_id,created_at),
  INDEX(operation_code,created_at),
  INDEX(source,created_at),
  UNIQUE KEY uq_cloud_operation_request(request_id),
  CONSTRAINT fk_cloud_operations_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_cloud_operations_device FOREIGN KEY(device_id) REFERENCES devices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cloud_device_locations (
  device_id CHAR(36) PRIMARY KEY,
  latitude DECIMAL(6,2) NULL,
  longitude DECIMAL(6,2) NULL,
  city_label VARCHAR(100) NOT NULL DEFAULT '',
  country_code CHAR(2) NOT NULL DEFAULT '',
  provider VARCHAR(40) NOT NULL DEFAULT '',
  map_public TINYINT(1) NOT NULL DEFAULT 0,
  consent_at DATETIME NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_cloud_device_locations_device FOREIGN KEY(device_id) REFERENCES devices(id) ON DELETE CASCADE,
  INDEX(map_public,updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cloud_admin_audit (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_user_id BIGINT UNSIGNED NULL,
  action_code VARCHAR(100) NOT NULL,
  object_type VARCHAR(80) NOT NULL DEFAULT '',
  object_id VARCHAR(120) NOT NULL DEFAULT '',
  details_json JSON NOT NULL,
  request_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX(actor_user_id,created_at),
  INDEX(object_type,object_id,created_at),
  CONSTRAINT fk_cloud_admin_audit_user FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO cloud_site_settings(setting_key,setting_value,is_public) VALUES
('site_name','DCP — Device Connectivity Platform',1),
('site_tagline','Your devices. Your AI. One secure connection.',1),
('default_locale','en',1),
('maintenance_mode','0',0),
('map_public_enabled','1',1);

INSERT IGNORE INTO cloud_site_pages(page_key,slug,title_ar,title_en,content_ar,content_en,meta_description_ar,meta_description_en,status,sort_order) VALUES
('home','/', 'منصة DCP الرسمية','DCP Official Platform','السحابة تنسّق اتصال أجهزتك، بينما يظل التنفيذ والتحقق النهائي على أجهزتك.','Cloud coordinates your device connections while execution and final authorization remain on your devices.','DCP منصة آمنة لربط وإدارة الأجهزة والاتصالات.','DCP securely connects and manages your devices.','published',0),
('security','security','الأمان والخصوصية','Security & Privacy','DCP Cloud تنسّق الهوية والحضور والاقتران. لا تنفّذ أوامر أو تفتح ملفات على السحابة؛ التنفيذ والتحقق النهائي محليان على الجهاز.','DCP Cloud coordinates identity, presence and pairing. It does not execute commands or open files in the cloud, while execution and final authorization remain on the device.','نموذج أمان DCP والخصوصية.','DCP security and privacy model.','published',10),
('developers','developers','للمطورين','For Developers','يمكن للمطورين استخدام DCP Core المفتوح المصدر مع خادمهم الخاص عبر تعديل إعداد DCP_CLOUD_URL في ملف البيئة. واجهات DCP Cloud الرسمية التجارية تظل مستقلة عن حزمة Core.','Developers can use open-source DCP Core with their own server by changing DCP_CLOUD_URL in the environment file. Official commercial DCP Cloud services remain separate from the Core package.','وثائق المطورين وربط DCP Cloud.','Developer documentation and DCP Cloud integration.','published',20),
('docs','docs','التوثيق','Documentation','تعرف على التثبيت وربط الأجهزة وإدارة الاتصالات.','Learn about installation, device pairing and connection management.','توثيق DCP.','DCP documentation.','published',30),
('privacy','privacy','سياسة الخصوصية','Privacy Policy','تُعرض مواقع الأجهزة على الخريطة اختيارياً فقط. عند تفعيلها، يُرسل عنوان IP الخاص بنبضة الجهاز عبر HTTPS إلى IPWho.is لتقدير موقع تقريبي؛ لا تحفظ DCP عنوان IP الخام، وتخزن إحداثيات مقربة وتعرض نقاطاً مجمعة دون هوية الجهاز.','Device map visibility is opt-in. When enabled, the device heartbeat IP is sent over HTTPS to IPWho.is for coarse geolocation. DCP does not store the raw IP, and it stores rounded coordinates and publishes aggregated markers without device identity.','ملخص خصوصية مبدئي؛ يجب مراجعته قانونياً قبل الإطلاق العام.','Initial privacy summary, requires legal review before public launch.','published',40),
('terms','terms','الشروط والأحكام','Terms of Service','استخدام DCP Cloud يخضع لشروط الخدمة وسياسات الأمان المنشورة.','Use of DCP Cloud is subject to the published terms and security policies.','مسودة أولية لشروط الخدمة؛ تتطلب مراجعة قانونية قبل الإطلاق العام.','Initial terms draft, requires legal review before public launch.','published',50);

INSERT IGNORE INTO cloud_site_navigation(nav_key,item_key,label_ar,label_en,url,sort_order,is_active,visibility) VALUES
('main','features','المميزات','Features','/#features',10,1,'public'),
('main','security','الأمان','Security','/security',20,1,'public'),
('main','developers','للمطورين','Developers','/developers',30,1,'public'),
('main','docs','التوثيق','Docs','/docs',40,1,'public'),
('main','login','تسجيل الدخول','Sign in','/login',90,1,'public'),
('main','register','إنشاء حساب','Create account','/register',100,1,'public');
