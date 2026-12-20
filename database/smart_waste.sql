-- =====================================================================
--  GIS Based Smart Waste Route Optimization for Urban Municipalities
--  MySQL / MariaDB database  (works with XAMPP: phpMyAdmin -> Import)
-- =====================================================================
--  Tables : admins, wards, collection_points, vehicles, schedules,
--           routes, activity_log
--  View   : ward_summary
--  Sample data: 3 wards in Jayanagar, Bengaluru. Collection points are
--  placed on real roads (OpenStreetMap); names, loads, vehicles and
--  drivers are sample values for the demo.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS smart_waste CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE smart_waste;

SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW  IF EXISTS ward_summary;
DROP TABLE IF EXISTS activity_log, routes, schedules, collection_points, vehicles, wards, admins;
SET FOREIGN_KEY_CHECKS = 1;

-- Municipality staff who can log in to the admin portal
CREATE TABLE admins (
  admin_id      INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,          -- bcrypt hash, never the plain password
  full_name     VARCHAR(100) NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Wards / areas; each has a depot where routes start and end
CREATE TABLE wards (
  ward_id    INT AUTO_INCREMENT PRIMARY KEY,
  ward_no    VARCHAR(10)  NOT NULL UNIQUE,
  ward_name  VARCHAR(100) NOT NULL,
  zone       VARCHAR(50)  NOT NULL,
  depot_name VARCHAR(150) NOT NULL,
  depot_lat  DECIMAL(9,6) NOT NULL,
  depot_lng  DECIMAL(9,6) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CHECK (depot_lat BETWEEN -90 AND 90),
  CHECK (depot_lng BETWEEN -180 AND 180)
) ENGINE=InnoDB;

-- Places where the vehicle stops to collect waste
CREATE TABLE collection_points (
  point_id       INT AUTO_INCREMENT PRIMARY KEY,
  ward_id        INT NOT NULL,
  point_name     VARCHAR(100) NOT NULL,
  landmark       VARCHAR(150) NULL,
  latitude       DECIMAL(9,6) NOT NULL,
  longitude      DECIMAL(9,6) NOT NULL,
  waste_type     ENUM('Mixed','Wet','Dry','Bulk') NOT NULL DEFAULT 'Mixed',
  est_kg_per_day INT NOT NULL DEFAULT 50,
  existing_seq   INT NOT NULL DEFAULT 0,        -- order the driver follows today
  status         ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ward_id) REFERENCES wards(ward_id) ON DELETE CASCADE,
  CHECK (latitude BETWEEN -90 AND 90),
  CHECK (longitude BETWEEN -180 AND 180),
  CHECK (est_kg_per_day > 0)
) ENGINE=InnoDB;

-- Collection vehicles
CREATE TABLE vehicles (
  vehicle_id   INT AUTO_INCREMENT PRIMARY KEY,
  reg_no       VARCHAR(20)  NOT NULL UNIQUE,
  vehicle_type ENUM('Auto tipper','Tractor trailer','Compactor') NOT NULL,
  capacity_kg  INT NOT NULL,
  driver_name  VARCHAR(100) NOT NULL,
  driver_phone VARCHAR(15)  NULL,
  status       ENUM('Available','Maintenance') NOT NULL DEFAULT 'Available',
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CHECK (capacity_kg > 0)
) ENGINE=InnoDB;

-- Which vehicle collects in which ward, on which day and time
CREATE TABLE schedules (
  schedule_id    INT AUTO_INCREMENT PRIMARY KEY,
  ward_id        INT NOT NULL,
  vehicle_id     INT NOT NULL,
  collection_day ENUM('Daily','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
  waste_type     ENUM('All','Wet','Dry','Bulk') NOT NULL DEFAULT 'All',
  start_time     TIME NOT NULL,
  end_time       TIME NOT NULL,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ward_id)    REFERENCES wards(ward_id)       ON DELETE CASCADE,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(vehicle_id) ON DELETE CASCADE,
  CHECK (end_time > start_time)
) ENGINE=InnoDB;

-- Optimised routes saved from the Route Optimizer page
CREATE TABLE routes (
  route_id        INT AUTO_INCREMENT PRIMARY KEY,
  ward_id         INT NOT NULL,
  vehicle_id      INT NOT NULL,
  stops_json      TEXT NOT NULL,                -- [{"p":point_id,"t":trip,"km":cumulative km,"min":minutes from start}]
  trips           TINYINT NOT NULL DEFAULT 1,
  existing_km     DECIMAL(7,2) NOT NULL,
  optimized_km    DECIMAL(7,2) NOT NULL,
  distance_source ENUM('road','straight-line') NOT NULL DEFAULT 'road',
  geometry_json   LONGTEXT NULL,                -- road path [[lat,lng],...] for the map
  status          ENUM('Draft','Published') NOT NULL DEFAULT 'Draft',
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  published_at    DATETIME NULL,
  FOREIGN KEY (ward_id)    REFERENCES wards(ward_id)       ON DELETE CASCADE,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(vehicle_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Every insert / update / delete done from the admin portal
CREATE TABLE activity_log (
  log_id     INT AUTO_INCREMENT PRIMARY KEY,
  admin_id   INT NULL,
  action     VARCHAR(20)  NOT NULL,
  details    VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (admin_id) REFERENCES admins(admin_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- View used by the dashboard: points and waste per ward (JOIN + GROUP BY)
CREATE VIEW ward_summary AS
SELECT w.ward_id, w.ward_no, w.ward_name,
       COUNT(p.point_id)                AS active_points,
       COALESCE(SUM(p.est_kg_per_day),0) AS kg_per_day
FROM wards w
LEFT JOIN collection_points p ON p.ward_id = w.ward_id AND p.status = 'Active'
GROUP BY w.ward_id, w.ward_no, w.ward_name;

-- =====================================================================
--  Sample data
-- =====================================================================

-- Default login: admin / admin123  (change it after the demo)
INSERT INTO admins (username, password_hash, full_name) VALUES
('admin', '$2y$10$mDRlfHOL9qdxm4AxfT0YJ.WMzk489hnfxIU1Z2iLc5r1CBTO8slw.', 'Ward Admin');

INSERT INTO wards (ward_no, ward_name, zone, depot_name, depot_lat, depot_lng) VALUES
('W-01', 'Jayanagar 4th Block', 'South', 'Jayanagar 4th Block ward depot, 33rd Cross Road', 12.926342, 77.583302),
('W-02', 'Jayanagar 4T Block', 'South', 'Jayanagar 4T Block ward depot, 26th Main Road', 12.9225, 77.593502),
('W-03', 'Jayanagar East', 'South', 'Jayanagar East ward depot, 1st Cross Road', 12.931602, 77.591049);

INSERT INTO vehicles (reg_no, vehicle_type, capacity_kg, driver_name, driver_phone, status) VALUES
('KA-05-AB-2231', 'Auto tipper', 750, 'Ramesh K', '9000000001', 'Available'),
('KA-05-AC-1187', 'Auto tipper', 750, 'Manjunath S', '9000000002', 'Available'),
('KA-05-AD-4410', 'Auto tipper', 650, 'Prakash N', '9000000003', 'Available'),
('KA-05-AE-0912', 'Compactor', 3000, 'Shivakumar R', '9000000004', 'Available'),
('KA-05-AF-3375', 'Tractor trailer', 1500, 'Imran Pasha', '9000000005', 'Maintenance');

INSERT INTO collection_points (ward_id, point_name, landmark, latitude, longitude, waste_type, est_kg_per_day, existing_seq) VALUES
(1, '29th Cross Road point', 'Geetha Colony', 12.929503, 77.585214, 'Mixed', 55, 1),
(1, '8C Main Road point', 'Byrasandra', 12.929243, 77.583145, 'Dry', 65, 2),
(1, '6th Main Road point', 'Byrasandra', 12.928631, 77.581107, 'Mixed', 95, 3),
(1, '7th Main Road point', 'Byrasandra', 12.927427, 77.58177, 'Wet', 60, 4),
(1, '31st Cross Road point', 'Geetha Colony', 12.927229, 77.586169, 'Mixed', 95, 5),
(1, '34th Cross Road point', 'Byrasandra', 12.925501, 77.585174, 'Mixed', 85, 6),
(1, '35 A Cross Road point', 'Byrasandra', 12.924389, 77.583457, 'Mixed', 105, 7),
(1, '6th Main Road point 2', 'Byrasandra', 12.924124, 77.581165, 'Mixed', 120, 8),
(1, '10th A Main Road point', 'Byrasandra', 12.923796, 77.585405, 'Wet', 130, 9),
(1, '7th Main Road point 2', 'Pattabhirama Nagara', 12.922772, 77.581813, 'Mixed', 50, 10),
(2, '19th Main Road point', 'Tilak Nagara', 12.923612, 77.590168, 'Dry', 55, 1),
(2, '38th Cross Road point', 'Pattabhirama Nagara', 12.921649, 77.590799, 'Wet', 70, 2),
(2, '22nd Main Road point', 'Tilak Nagara', 12.925318, 77.591555, 'Mixed', 115, 3),
(2, '36th Cross Road point', 'Tilak Nagara', 12.923268, 77.591605, 'Mixed', 85, 4),
(2, '25th Main Road point', 'Jayanagar East', 12.920704, 77.592925, 'Bulk', 200, 5),
(2, '26th A Main road point', 'Tilak Nagara', 12.925204, 77.594203, 'Wet', 80, 6),
(2, '38 B Cross Road point', 'Jayanagar East', 12.920917, 77.594462, 'Mixed', 85, 7),
(2, '37th Cross Road point', 'Abdul Kalam Nagar', 12.922501, 77.595704, 'Wet', 120, 8),
(2, '35 D Cross Road point', 'NAL Layout', 12.923674, 77.596437, 'Mixed', 110, 9),
(3, 'B Main Road point', 'Canara Bank Colony', 12.928346, 77.59015, 'Mixed', 95, 1),
(3, 'Swagath Road point 2', 'Tilak Nagar', 12.928482, 77.591676, 'Bulk', 155, 2),
(3, 'Swagath Road point', 'Tilak Nagar', 12.928553, 77.593262, 'Bulk', 180, 3),
(3, '4th Cross LIC Colony point', 'Canara Bank Colony', 12.929891, 77.59116, 'Mixed', 120, 4),
(3, '2nd Cross LIC Colony point', 'Canara Bank Colony', 12.930051, 77.594023, 'Bulk', 195, 5),
(3, '8th Main Road point', 'Canara Bank Colony', 12.930526, 77.592562, 'Wet', 75, 6),
(3, '7th Main Road point', 'Canara Bank Colony', 12.932898, 77.592338, 'Dry', 40, 7),
(3, '4th Cross Road point', 'Canara Bank Colony', 12.934251, 77.592614, 'Bulk', 160, 8);

INSERT INTO schedules (ward_id, vehicle_id, collection_day, waste_type, start_time, end_time) VALUES
(1, 1, 'Daily', 'All', '06:30', '09:30'),
(1, 4, 'Wednesday', 'Dry', '14:00', '16:00'),
(2, 2, 'Daily', 'All', '07:00', '10:00'),
(2, 4, 'Sunday', 'Bulk', '15:00', '17:00'),
(3, 3, 'Daily', 'All', '06:00', '09:00'),
(3, 4, 'Friday', 'Dry', '14:00', '16:00');

INSERT INTO routes (ward_id, vehicle_id, stops_json, trips, existing_km, optimized_km, distance_source, geometry_json, status, published_at) VALUES
(1, 1, '[{"p":4,"t":1,"km":0.28,"min":1},{"p":3,"t":1,"km":0.51,"min":5},{"p":2,"t":1,"km":0.8,"min":9},{"p":1,"t":1,"km":1.48,"min":15},{"p":8,"t":2,"km":2.53,"min":32},{"p":10,"t":2,"km":2.75,"min":36},{"p":7,"t":2,"km":3.17,"min":41},{"p":9,"t":2,"km":3.54,"min":45},{"p":6,"t":2,"km":3.76,"min":49},{"p":5,"t":2,"km":4.05,"min":53}]', 2, 6.03, 4.47, 'road', '[[12.92634,77.5833],[12.92634,77.58308],[12.92635,77.58285],[12.92635,77.58234],[12.92636,77.58187],[12.92636,77.58178],[12.92642,77.58178],[12.92743,77.58177],[12.92863,77.58176],[12.92872,77.58174],[12.92849,77.58151],[12.92811,77.58111],[12.92818,77.58111],[12.92863,77.58111],[12.92873,77.58111],[12.92872,77.58158],[12.92872,77.58174],[12.92871,77.58229],[12.9287,77.58271],[12.9287,77.58281],[12.9287,77.58313],[12.92924,77.58315],[12.93011,77.58317],[12.93048,77.58357],[12.93073,77.58372],[12.93082,77.58372],[12.93082,77.58377],[12.93081,77.5838],[12.93078,77.58387],[12.93078,77.58396],[12.93078,77.58438],[12.93077,77.5848],[12.93077,77.58495],[12.93077,77.58522],[12.93076,77.58562],[12.93076,77.58606],[12.93024,77.58606],[12.92985,77.58604],[12.9295,77.58604],[12.9295,77.58599],[12.9295,77.58521],[12.9295,77.58502],[12.9295,77.58494],[12.92912,77.58493],[12.92864,77.58493],[12.92864,77.58491],[12.92864,77.58486],[12.92865,77.58479],[12.92865,77.58478],[12.92866,77.58457],[12.92868,77.58409],[12.92868,77.58403],[12.92869,77.58382],[12.92855,77.58377],[12.92833,77.58369],[12.92814,77.58364],[12.92799,77.58359],[12.92782,77.58354],[12.92757,77.58351],[12.92735,77.5835],[12.92717,77.58348],[12.92686,77.58357],[12.92671,77.58361],[12.92638,77.58379],[12.92633,77.5838],[12.92634,77.58371],[12.92634,77.58358],[12.92634,77.5833],[12.92634,77.58308],[12.92635,77.58285],[12.92635,77.58234],[12.92636,77.58187],[12.92636,77.58178],[12.92636,77.58114],[12.92632,77.58114],[12.92489,77.58116],[12.92412,77.58116],[12.92351,77.58117],[12.92344,77.58117],[12.92339,77.58118],[12.92334,77.58118],[12.92184,77.58119],[12.92177,77.58119],[12.92177,77.58182],[12.92179,77.58182],[12.92184,77.58182],[12.9224,77.58182],[12.92277,77.58181],[12.92286,77.58181],[12.92332,77.58181],[12.92338,77.58181],[12.92343,77.58181],[12.9235,77.58181],[12.9244,77.5818],[12.9244,77.58187],[12.9244,77.58231],[12.92439,77.58274],[12.92439,77.58346],[12.92439,77.58367],[12.92439,77.58372],[12.92438,77.58379],[12.92427,77.58379],[12.92419,77.58379],[12.92348,77.58378],[12.92338,77.58377],[12.92338,77.58384],[12.92338,77.58386],[12.92338,77.58419],[12.92335,77.58426],[12.92335,77.58486],[12.92334,77.5854],[12.92339,77.5854],[12.92343,77.5854],[12.92344,77.5854],[12.9238,77.5854],[12.9255,77.58543],[12.9255,77.58517],[12.9255,77.58491],[12.92586,77.58491],[12.92631,77.58492],[12.9263,77.58544],[12.92629,77.58583],[12.92629,77.58589],[12.92629,77.58596],[12.92679,77.58621],[12.92714,77.5863],[12.92723,77.58631],[12.92723,77.58625],[12.92723,77.58617],[12.92724,77.5858],[12.92725,77.58534],[12.92726,77.5851],[12.92727,77.58497],[12.92727,77.58496],[12.92726,77.58495],[12.92726,77.58495],[12.92725,77.58495],[12.92681,77.58494],[12.92631,77.58492],[12.92633,77.5838],[12.92634,77.58371],[12.92634,77.58358],[12.92634,77.5833]]', 'Published', NOW()),
(2, 2, '[{"p":17,"t":1,"km":0.28,"min":1},{"p":15,"t":1,"km":0.49,"min":5},{"p":12,"t":1,"km":0.82,"min":9},{"p":11,"t":1,"km":1.24,"min":14},{"p":13,"t":1,"km":1.58,"min":18},{"p":14,"t":1,"km":1.82,"min":22},{"p":18,"t":2,"km":2.41,"min":38},{"p":19,"t":2,"km":2.72,"min":42},{"p":16,"t":2,"km":3.13,"min":47}]', 2, 5.86, 3.5, 'road', '[[12.9225,77.5935],[12.92224,77.59351],[12.92198,77.5935],[12.92162,77.5935],[12.92127,77.5935],[12.92094,77.59349],[12.92093,77.59388],[12.92092,77.59446],[12.9209,77.59517],[12.92054,77.59516],[12.92055,77.59473],[12.92056,77.59444],[12.92057,77.5938],[12.92058,77.59355],[12.92059,77.59344],[12.9206,77.59292],[12.9207,77.59292],[12.92162,77.59293],[12.92162,77.59247],[12.92163,77.592],[12.92164,77.5915],[12.92165,77.59102],[12.92165,77.5908],[12.92165,77.59057],[12.92165,77.59054],[12.92165,77.59051],[12.92165,77.59012],[12.92165,77.58965],[12.92165,77.58957],[12.92165,77.58952],[12.92168,77.58952],[12.92208,77.58953],[12.92249,77.58954],[12.92285,77.58957],[12.92323,77.58957],[12.92331,77.58957],[12.92331,77.58964],[12.9233,77.59017],[12.92361,77.59017],[12.92493,77.59018],[12.92492,77.59067],[12.92542,77.59068],[12.92542,77.59102],[12.92542,77.59111],[12.92542,77.59113],[12.92541,77.59156],[12.92532,77.59155],[12.9249,77.59155],[12.92426,77.59154],[12.92394,77.59153],[12.92327,77.59152],[12.92327,77.59161],[12.92326,77.592],[12.92326,77.59203],[12.92325,77.59264],[12.92322,77.59343],[12.92322,77.59351],[12.92316,77.5935],[12.92282,77.5935],[12.92252,77.5935],[12.9225,77.5935],[12.92224,77.59351],[12.92222,77.59521],[12.92251,77.59521],[12.9225,77.5957],[12.92248,77.59694],[12.92248,77.597],[12.92276,77.59701],[12.92316,77.59702],[12.92366,77.59703],[12.92366,77.59697],[12.92367,77.59644],[12.92369,77.59524],[12.92418,77.59526],[12.92471,77.59527],[12.9248,77.59527],[12.92508,77.59528],[12.92541,77.59529],[12.92543,77.59452],[12.92544,77.59421],[12.9252,77.5942],[12.9248,77.5942],[12.92474,77.5942],[12.92419,77.59419],[12.92421,77.59354],[12.92372,77.59353],[12.92322,77.59351],[12.92316,77.5935],[12.92282,77.5935],[12.92252,77.5935],[12.9225,77.5935]]', 'Published', NOW()),
(3, 3, '[{"p":22,"t":1,"km":0.65,"min":3},{"p":21,"t":1,"km":0.91,"min":7},{"p":20,"t":1,"km":1.1,"min":10},{"p":26,"t":2,"km":2.08,"min":27},{"p":27,"t":2,"km":2.27,"min":31},{"p":25,"t":2,"km":2.7,"min":36},{"p":24,"t":2,"km":2.91,"min":40},{"p":23,"t":2,"km":3.26,"min":44}]', 2, 4.34, 3.66, 'road', '[[12.9316,77.59105],[12.93169,77.59085],[12.93193,77.59095],[12.93184,77.59117],[12.93182,77.59126],[12.93176,77.59143],[12.93169,77.59168],[12.93162,77.59188],[12.93158,77.59203],[12.93156,77.59209],[12.93155,77.59219],[12.93154,77.5923],[12.93153,77.5926],[12.93145,77.5926],[12.93117,77.59257],[12.93059,77.59256],[12.93008,77.59255],[12.92969,77.59253],[12.92961,77.59253],[12.92928,77.59253],[12.92907,77.59252],[12.92897,77.59252],[12.92895,77.59252],[12.92882,77.59251],[12.92855,77.5925],[12.92856,77.59292],[12.92855,77.59313],[12.92855,77.59326],[12.92856,77.59357],[12.92855,77.59364],[12.92848,77.59363],[12.92848,77.59356],[12.92848,77.59292],[12.92847,77.5925],[12.92847,77.5923],[12.92848,77.59168],[12.92848,77.5916],[12.92849,77.59128],[12.92851,77.59072],[12.92852,77.59047],[12.92776,77.59045],[12.92777,77.59015],[12.92835,77.59015],[12.92852,77.59015],[12.92853,77.58986],[12.92854,77.58958],[12.92856,77.58951],[12.92855,77.58945],[12.92855,77.58944],[12.92857,77.58936],[12.92862,77.58916],[12.92865,77.5891],[12.92871,77.58898],[12.92884,77.5888],[12.9293,77.58905],[12.92974,77.5893],[12.93001,77.58945],[12.93028,77.5896],[12.93058,77.58976],[12.93085,77.58991],[12.93116,77.59009],[12.9316,77.59034],[12.93143,77.59074],[12.93169,77.59085],[12.9316,77.59105],[12.93158,77.5911],[12.93153,77.59122],[12.93126,77.59201],[12.9315,77.59207],[12.93156,77.59209],[12.93155,77.59219],[12.93154,77.5923],[12.932,77.59231],[12.93257,77.59233],[12.93289,77.59234],[12.9329,77.59234],[12.93329,77.59234],[12.93372,77.59237],[12.93373,77.59208],[12.93373,77.59182],[12.93373,77.5918],[12.93399,77.5918],[12.93427,77.59181],[12.93425,77.59261],[12.93425,77.5927],[12.93396,77.59269],[12.93373,77.59268],[12.93346,77.59265],[12.93257,77.59263],[12.93228,77.59262],[12.932,77.59261],[12.93153,77.5926],[12.93145,77.5926],[12.93117,77.59257],[12.93059,77.59256],[12.93053,77.59256],[12.93008,77.59255],[12.93008,77.59301],[12.93007,77.59338],[12.93006,77.59369],[12.93005,77.59384],[12.93005,77.59402],[12.93005,77.59426],[12.92986,77.59426],[12.92968,77.59426],[12.92968,77.59369],[12.92952,77.59368],[12.92961,77.59253],[12.92969,77.59253],[12.9297,77.59247],[12.92972,77.59182],[12.92973,77.59169],[12.92973,77.59165],[12.92987,77.5912],[12.92989,77.59116],[12.93002,77.59083],[12.93058,77.58976],[12.93085,77.58991],[12.93116,77.59009],[12.9316,77.59034],[12.93143,77.59074],[12.93169,77.59085],[12.9316,77.59105]]', 'Published', NOW());

INSERT INTO activity_log (admin_id, action, details) VALUES (1, 'SETUP', 'Database created with sample data for 3 wards');
