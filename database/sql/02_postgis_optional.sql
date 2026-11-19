-- Optional PostGIS enhancement. Run AFTER 01_postgresql_schema.sql.
-- Requires PostGIS to be installed on the PostgreSQL server.

BEGIN;
CREATE EXTENSION IF NOT EXISTS postgis;
SET search_path TO laporfasilitas, public;

ALTER TABLE reports
    ADD COLUMN IF NOT EXISTS location geography(Point, 4326);

UPDATE reports
SET location = ST_SetSRID(ST_MakePoint(longitude::double precision, latitude::double precision), 4326)::geography
WHERE latitude IS NOT NULL AND longitude IS NOT NULL AND location IS NULL;

CREATE INDEX IF NOT EXISTS reports_location_gist_idx
    ON reports USING GIST (location);

CREATE OR REPLACE FUNCTION fn_sync_report_geography()
RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    NEW.location := ST_SetSRID(
        ST_MakePoint(NEW.longitude::double precision, NEW.latitude::double precision), 4326
    )::geography;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_reports_sync_geography ON reports;
CREATE TRIGGER trg_reports_sync_geography
BEFORE INSERT OR UPDATE OF latitude, longitude ON reports
FOR EACH ROW EXECUTE FUNCTION fn_sync_report_geography();

COMMIT;

-- Nearby reports example (parameters are longitude, latitude, radius in meters):
-- SELECT id, title,
--        ST_Distance(location, ST_SetSRID(ST_MakePoint(:longitude, :latitude), 4326)::geography) AS distance_m
-- FROM laporfasilitas.reports
-- WHERE publication_status = 'published'
--   AND deleted_at IS NULL
--   AND ST_DWithin(location, ST_SetSRID(ST_MakePoint(:longitude, :latitude), 4326)::geography, :radius_m)
-- ORDER BY distance_m ASC;
