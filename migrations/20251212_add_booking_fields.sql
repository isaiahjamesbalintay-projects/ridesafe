-- Migration: add new booking fields for UI/UX improvements
-- Adds: pickup_barangay, destination_barangay, num_passengers, cash_on_hand

ALTER TABLE bookings
  ADD COLUMN pickup_barangay VARCHAR(100) NULL AFTER pickup_lng,
  ADD COLUMN destination_barangay VARCHAR(100) NULL AFTER dropoff_lng,
  ADD COLUMN num_passengers TINYINT UNSIGNED NULL AFTER destination_barangay,
  ADD COLUMN cash_on_hand DECIMAL(10,2) NULL AFTER num_passengers;

-- Optional indexes for filtering/reporting
ALTER TABLE bookings
  ADD INDEX idx_bookings_pickup_barangay (pickup_barangay),
  ADD INDEX idx_bookings_destination_barangay (destination_barangay),
  ADD INDEX idx_bookings_num_passengers (num_passengers);
