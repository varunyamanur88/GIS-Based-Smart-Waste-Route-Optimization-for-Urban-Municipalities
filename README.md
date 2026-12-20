# GIS Based Smart Waste Route Optimization for Urban Municipalities

A web application for a municipality to record its waste collection network, plan the
shortest collection route on real roads, and publish collection timings for citizens.

**Stack:** HTML5, CSS3, JavaScript · PHP (PDO) · MySQL / MariaDB (XAMPP) · Leaflet + OpenStreetMap · OSRM road distances

---

## 1. Run it on XAMPP

1. Install XAMPP (PHP 7.4 or newer). Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.
2. Copy the `smart-waste` folder into XAMPP's `htdocs` folder:
   - Windows: `C:\xampp\htdocs\smart-waste`
   - macOS: `/Applications/XAMPP/htdocs/smart-waste`
3. Open **http://localhost/phpmyadmin** → **Import** → choose `database/smart_waste.sql` → **Import**.
   This creates the `smart_waste` database with tables and sample data. Import it again any time to reset.
4. Open **http://localhost/smart-waste/**
5. Admin login: **admin / admin123**

If your MySQL password is not empty, or MySQL runs on another port, edit `config/db.php`.
The map and road distances need internet. Without internet, choose “Straight line × 1.3” on the optimizer.

## 2. Pages

| Page | Who | What it does |
|---|---|---|
| `index.php` | Public | Landing page: admin portal or citizen view |
| `login.php` / `logout.php` | Admin | Login with PHP sessions and a bcrypt password hash |
| `dashboard.php` | Admin | KPIs, map of all points and routes, today's collections, distance saved, waste mix, activity log |
| `wards.php` | Admin | Insert / edit / delete / display wards and their depot (pick on map) |
| `points.php` | Admin | Insert / edit / delete / display collection points (click map for location), filter by ward, search |
| `vehicles.php` | Admin | Insert / edit / delete / display vehicles, capacity and driver |
| `schedules.php` | Admin | Insert / edit / delete / display collection days and times; blocks double-booking a vehicle |
| `routes.php` | Admin | Route optimizer: existing vs optimised route, save as draft, publish, unpublish, delete |
| `citizen.php` | Public | Published route, stop list with estimated pickup time, collection days, nearest stop finder |

## 3. Folder structure

```
smart-waste/
├── index.php, login.php, logout.php, citizen.php
├── dashboard.php, wards.php, points.php, vehicles.php, schedules.php, routes.php
├── config/db.php            database connection (PDO)
├── includes/functions.php   session, login check, CSRF token, flash messages, helpers
├── includes/header.php      sidebar + top bar of admin pages
├── includes/footer.php      delete-confirmation box + scripts
├── assets/css/style.css     all styling (responsive)
├── assets/js/app.js         map helpers, delete confirmation, table search, map picker
├── assets/js/route.js       route optimisation algorithm
├── assets/js/optimizer.js   route optimizer page
├── assets/js/dashboard.js   dashboard map
├── assets/js/citizen.js     citizen map + nearest stop
├── assets/vendor/leaflet/   map library (local copy)
└── database/smart_waste.sql tables, view and sample data
```

## 4. Database design

| Table | Key columns | Purpose |
|---|---|---|
| `admins` | admin_id, username (UNIQUE), password_hash | Municipality staff who can log in |
| `wards` | ward_id, ward_no (UNIQUE), ward_name, zone, depot_lat, depot_lng | Areas; each has a depot where routes start and end |
| `collection_points` | point_id, ward_id → wards, latitude, longitude, waste_type, est_kg_per_day, existing_seq, status | Where the vehicle stops |
| `vehicles` | vehicle_id, reg_no (UNIQUE), vehicle_type, capacity_kg, driver_name, status | Collection vehicles |
| `schedules` | schedule_id, ward_id → wards, vehicle_id → vehicles, collection_day, start_time, end_time | Which vehicle collects where and when |
| `routes` | route_id, ward_id → wards, vehicle_id → vehicles, stops_json, existing_km, optimized_km, geometry_json, status | Saved and published routes |
| `activity_log` | log_id, admin_id → admins, action, details | Audit trail of every change |

- **Relationships:** a ward has many collection points, schedules and routes (1 : N). A vehicle has many schedules and routes (1 : N).
- **Foreign keys** use `ON DELETE CASCADE`: deleting a ward also deletes its points, schedules and routes.
- **Constraints:** `UNIQUE` (ward_no, reg_no, username), `CHECK` (latitude/longitude range, capacity > 0, end_time > start_time), `ENUM` for fixed values.
- **View:** `ward_summary` (LEFT JOIN + GROUP BY) gives active points and kg/day per ward; used on the dashboard and wards page.
- **Transaction:** publishing a route un-publishes the ward's old route and publishes the new one in one transaction (`routes.php`).

## 5. Where each database operation happens

| Operation | Example | File |
|---|---|---|
| INSERT | `INSERT INTO collection_points (...) VALUES (?, ?, ...)` | wards.php, points.php, vehicles.php, schedules.php, routes.php |
| UPDATE | `UPDATE vehicles SET ... WHERE vehicle_id = ?` | same pages (Edit button), routes.php (publish) |
| DELETE | `DELETE FROM wards WHERE ward_id = ?` | same pages (Delete button, with confirmation box) |
| DISPLAY (SELECT) | `SELECT ... FROM schedules s JOIN wards w ... JOIN vehicles v ...` | every page; dashboard uses sub-queries, GROUP BY and the view |

Each page follows the same pattern: the form posts back to the same page → PHP validates the input →
runs a prepared statement → stores a message → redirects (Post/Redirect/Get, so refreshing never repeats an insert) → the page shows the updated table.

## 6. How the route optimizer works (`assets/js/route.js`)

1. **Distances.** The depot and the ward's points are sent to OSRM (Open Source Routing Machine), which returns a road distance matrix from OpenStreetMap roads. Offline, straight-line distance × 1.3 is used.
2. **Existing route.** Points in the order drivers follow today (`existing_seq`). When the next point would overload the vehicle, it returns to the depot to unload and starts a new trip.
3. **Optimised route.** The **Clarke–Wright savings algorithm** starts with one trip per point and joins trips where the joining saves the most distance (saving = d(i,depot) + d(depot,j) − d(i,j)), never exceeding vehicle capacity. **2-opt** (reverse a segment) and **relocate** (move one stop) then remove crossings and detours in each trip. The better of this and an improved existing route is kept.
4. **Evaluation.** Distance, time, fuel and CO₂ for both routes. Assumptions (in `route.js`): 15 km/h average speed, 3 min per stop, 10 min unloading per trip, mileage 18 km/L (auto tipper), 6 km/L (tractor), 4 km/L (compactor), 2.68 kg CO₂ per litre of diesel.
5. **Publishing.** The admin saves the route; PHP checks every stop belongs to the ward and stores it. Citizens see only the published route, with pickup time = schedule start time + minutes to reach that stop.

Sample result (included data, real road distances): Jayanagar 4th Block 6.03 km → 4.47 km (26% shorter), 4T Block 5.86 → 3.50 km (40%), Jayanagar East 4.34 → 3.66 km (16%). These come from sample loads and an assumed existing order, not field measurements.

## 7. Security

- **SQL injection:** every query with user input uses PDO prepared statements (`?` placeholders).
- **Passwords:** stored as bcrypt hashes (`password_hash` / `password_verify`), never as plain text.
- **XSS:** all output passes through `htmlspecialchars` (`e()` in functions.php); JS uses `SW.esc()`.
- **CSRF:** every form carries a secret token checked by `verify_csrf()`.
- **Access control:** admin pages call `require_login()`; the citizen page is read-only and shows only published data.

## 8. Sample data

Three wards in Jayanagar, Bengaluru (4th Block, 4T Block, Jayanagar East) with 27 collection points.
Point locations were snapped to real roads with OpenStreetMap; ward numbers, waste loads, vehicles,
registration numbers, drivers and phone numbers are made-up demo values.

## 9. Likely viva questions

1. **Why PDO and not mysqli?** PDO supports prepared statements with one API for many databases and throws exceptions on errors.
2. **What is a prepared statement?** The SQL is sent with placeholders first and the values separately, so input can never change the query.
3. **What happens when a ward is deleted?** `ON DELETE CASCADE` removes its points, schedules and routes automatically.
4. **Why a view?** `ward_summary` keeps the JOIN + GROUP BY in one place; pages just `SELECT * FROM ward_summary`.
5. **Why a transaction when publishing?** Un-publishing the old route and publishing the new one must happen together, or citizens could see two routes or none.
6. **Which algorithm, and why not try every order?** Clarke–Wright savings + 2-opt. Trying every order of 10 points is 3.6 million routes and grows factorially; heuristics give near-optimal routes in milliseconds.
7. **How is vehicle capacity handled?** A trip is never joined if the total kg would exceed capacity; the vehicle goes back to the depot to unload.
8. **Where do road distances come from?** OSRM, an open-source routing engine on OpenStreetMap data.
9. **How is double booking prevented?** Before saving a schedule, a query checks for another schedule of the same vehicle on an overlapping day and time.
10. **What is Post/Redirect/Get?** After a form POST the page redirects, so pressing refresh does not submit the form again.

## 10. Limitations and future scope

- Waste per point is an estimate entered by the admin; smart-bin fill sensors could supply live values.
- Pickup times are estimates; live GPS tracking of vehicles could show the real position.
- The public OSRM demo server is for light use; a municipality would host its own OSRM server.
- One route per vehicle per ward; multi-vehicle fleet routing across wards is a natural next step.
