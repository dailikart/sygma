-- Demo data for Map & Routes → Travel allowance, loaded by build_demo_sql.sh after the test run.
-- Generated from fixed lead / customer / user ids of tests/e2e/full_flow.sh (ravi = 2, service1 = 9, demo = 1, mgr = 10).
-- Dates are relative to the newest lead (@R), so the nightly demo reset moves them to the last two weeks.
-- Travel allowance: two weeks of GPS check-ins for ravi (marketing), service1 (AMC) and demo, rates, and last week's claims.
SET @R = (SELECT DATE(MAX(created_at)) FROM leads);
DELETE FROM checkins;
DELETE FROM travel_claims;
DELETE FROM settings WHERE `key` IN ('travelRate', 'travelRoadFactor', 'travelReturn', 'travelRates');
INSERT INTO settings (class, `key`, value, type, created_at, updated_at) VALUES ('Config\\Solar', 'travelRate', '3.5', 'string', NOW(), NOW()), ('Config\\Solar', 'travelRoadFactor', '1.3', 'string', NOW(), NOW()), ('Config\\Solar', 'travelReturn', '1', 'boolean', NOW(), NOW()), ('Config\\Solar', 'travelRates', '{"2":4}', 'string', NOW(), NOW());
INSERT INTO checkins (user_id, kind, ref_id, lead_id, customer_id, latitude, longitude, accuracy_m, distance_m, note, created_at) VALUES
(2,'lead',6,6,NULL,11.337859,77.709921,28,34,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 0 DAY), '10:20:13')),
(2,'lead',7,7,NULL,11.324658,77.713229,19,38,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 0 DAY), '11:45:47')),
(2,'lead',15,15,NULL,11.320646,77.737206,9,39,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 0 DAY), '15:10:15')),
(2,'lead',5,5,NULL,11.118447,77.330756,10,38,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 1 DAY), '10:40:45')),
(2,'lead',14,14,NULL,11.101440,77.358361,11,29,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 1 DAY), '12:30:24')),
(2,'lead',9,9,NULL,10.968205,78.078666,9,14,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 2 DAY), '11:05:46')),
(2,'lead',10,10,NULL,10.955168,78.081240,15,40,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 2 DAY), '12:15:12')),
(2,'lead',16,16,NULL,11.235945,78.190407,21,32,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 2 DAY), '16:00:19')),
(2,'lead',1,1,NULL,11.353033,77.695257,25,7,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 3 DAY), '10:10:53')),
(2,'lead',4,4,NULL,11.249745,77.500065,28,29,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 3 DAY), '14:20:22')),
(2,'lead',4,4,NULL,11.249898,77.500038,10,12,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 4 DAY), '11:30:46')),
(2,'lead',1,1,NULL,11.352648,77.694965,29,47,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 4 DAY), '15:40:44')),
(2,'lead',6,6,NULL,11.337942,77.710051,26,17,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 7 DAY), '10:05:39')),
(2,'lead',1,1,NULL,11.352889,77.694999,13,25,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 7 DAY), '11:20:54')),
(2,'lead',7,7,NULL,11.325224,77.712865,17,44,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 7 DAY), '13:00:43')),
(2,'lead',15,15,NULL,11.320996,77.737075,22,14,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 7 DAY), '16:15:28')),
(2,'lead',5,5,NULL,11.118587,77.330759,24,38,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 8 DAY), '10:30:36')),
(2,'lead',14,14,NULL,11.101232,77.357974,23,33,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 8 DAY), '12:00:36')),
(2,'lead',4,4,NULL,11.249631,77.500135,25,44,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 8 DAY), '15:30:46')),
(2,'lead',16,16,NULL,11.236131,78.190955,18,38,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 9 DAY), '11:10:54')),
(2,'lead',9,9,NULL,10.967980,78.078597,22,13,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 9 DAY), '13:20:14')),
(2,'lead',10,10,NULL,10.955372,78.081956,23,49,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 9 DAY), '14:05:54')),
(2,'lead',15,15,NULL,11.321131,77.736849,30,41,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 10 DAY), '12:00:29')),
(2,'lead',6,6,NULL,11.338118,77.710594,22,45,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 11 DAY), '10:45:28')),
(2,'lead',7,7,NULL,11.325173,77.713510,19,39,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 11 DAY), '12:10:11')),
(9,'customer',1,NULL,1,11.341353,77.717084,27,41,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 0 DAY), '09:50:17')),
(9,'customer',7,NULL,7,11.352995,77.694975,17,25,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 0 DAY), '11:30:18')),
(9,'customer',8,NULL,8,11.222091,78.174618,23,23,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 1 DAY), '11:00:15')),
(9,'customer',8,NULL,8,11.221633,78.174621,16,31,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 3 DAY), '10:40:18')),
(9,'customer',1,NULL,1,11.341255,77.717491,16,43,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 3 DAY), '15:00:55')),
(9,'customer',7,NULL,7,11.352932,77.695087,20,14,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 4 DAY), '10:15:24')),
(9,'customer',1,NULL,1,11.340721,77.716941,15,42,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 7 DAY), '10:00:52')),
(9,'customer',7,NULL,7,11.352787,77.695188,26,24,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 7 DAY), '11:40:21')),
(9,'customer',8,NULL,8,11.221710,78.174303,21,48,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 7 DAY), '15:20:44')),
(9,'customer',7,NULL,7,11.352895,77.695253,12,13,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 8 DAY), '11:15:54')),
(9,'customer',1,NULL,1,11.341287,77.717560,28,51,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 8 DAY), '12:40:53')),
(9,'customer',1,NULL,1,11.341192,77.717165,29,22,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 10 DAY), '10:30:45')),
(9,'customer',8,NULL,8,11.221814,78.174619,11,13,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 11 DAY), '11:00:40')),
(9,'customer',7,NULL,7,11.353107,77.694850,10,40,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 11 DAY), '14:30:23')),
(1,'lead',6,6,NULL,11.337953,77.709888,27,34,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 1 DAY), '11:00:13')),
(1,'lead',7,7,NULL,11.324682,77.713253,25,36,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 1 DAY), '12:00:16')),
(1,'lead',5,5,NULL,11.118859,77.331191,10,41,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 2 DAY), '10:30:23')),
(1,'lead',9,9,NULL,10.968191,78.078319,16,32,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 4 DAY), '11:20:32')),
(1,'lead',10,10,NULL,10.955182,78.081579,11,9,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 4 DAY), '12:10:41')),
(1,'lead',6,6,NULL,11.338394,77.710173,23,44,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 8 DAY), '10:50:29')),
(1,'lead',5,5,NULL,11.118169,77.330782,18,51,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 8 DAY), '14:30:57')),
(1,'lead',9,9,NULL,10.967912,78.078863,13,36,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 9 DAY), '11:30:43')),
(1,'lead',10,10,NULL,10.954718,78.081961,24,58,NULL,TIMESTAMP(DATE_SUB(@R, INTERVAL 9 DAY), '12:30:33'));
INSERT INTO travel_claims (user_id, period_from, period_to, days, visits, gps_km, km, rate, amount, status, note, approved_by, approved_at, paid_at, paid_how) VALUES
(2,DATE_SUB(@R, INTERVAL 13 DAY),DATE_SUB(@R, INTERVAL 7 DAY),5,13,442.0,442.0,4,1768,'paid',NULL,10,TIMESTAMP(DATE_SUB(@R, INTERVAL 6 DAY), '10:30:00'),TIMESTAMP(DATE_SUB(@R, INTERVAL 5 DAY), '17:00:00'),'Cash'),
(9,DATE_SUB(@R, INTERVAL 13 DAY),DATE_SUB(@R, INTERVAL 7 DAY),4,8,436.8,436.8,3.5,1529,'approved',NULL,10,TIMESTAMP(DATE_SUB(@R, INTERVAL 6 DAY), '10:30:00'),NULL,NULL),
(1,DATE_SUB(@R, INTERVAL 13 DAY),DATE_SUB(@R, INTERVAL 7 DAY),2,4,293.7,293.7,3.5,1028,'paid',NULL,10,TIMESTAMP(DATE_SUB(@R, INTERVAL 6 DAY), '10:30:00'),TIMESTAMP(DATE_SUB(@R, INTERVAL 5 DAY), '17:00:00'),'With salary');

-- Saved places (store, supplier, EB office) and this week's trips to them (not in last week's approved claims).
DELETE FROM field_places;
INSERT INTO field_places (id, name, type, address, latitude, longitude, active, created_at) VALUES
(1, 'Main store', 'store', 'Perundurai Road, Erode', 11.279000, 77.590000, 1, DATE_SUB(@R, INTERVAL 20 DAY)),
(2, 'Kerala Solar Traders', 'supplier', 'Sathy Road, Erode', 11.352000, 77.728000, 1, DATE_SUB(@R, INTERVAL 20 DAY)),
(3, 'EB office, Perundurai', 'eb', 'TANGEDCO section office', 11.276500, 77.583500, 1, DATE_SUB(@R, INTERVAL 20 DAY));
INSERT INTO checkins (user_id, kind, ref_id, lead_id, customer_id, latitude, longitude, accuracy_m, distance_m, note, created_at) VALUES
(9, 'place', 1, NULL, NULL, 11.279120, 77.590210, 12, 26, 'Took inverter spares', TIMESTAMP(DATE_SUB(@R, INTERVAL 3 DAY), '09:15:12')),
(2, 'place', 2, NULL, NULL, 11.351880, 77.727700, 15, 35, 'Collected panel samples', TIMESTAMP(DATE_SUB(@R, INTERVAL 2 DAY), '17:05:40')),
(1, 'place', 3, NULL, NULL, 11.276420, 77.583610, 10, 14, 'Net meter application', TIMESTAMP(DATE_SUB(@R, INTERVAL 1 DAY), '15:30:05'));

-- Day Route for the demo login also shows a site survey / installation planned for today.
UPDATE project_stages SET assigned_to = 1, planned_date = @R WHERE id = (SELECT id FROM (SELECT s.id FROM project_stages s JOIN projects p ON p.id = s.project_id
    WHERE s.stage IN ('survey', 'installation') AND s.status IN ('pending', 'active') AND p.status = 'active' ORDER BY s.status = 'active' DESC, s.id LIMIT 1) x);
