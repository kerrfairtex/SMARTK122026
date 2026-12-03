-- Migration 015: announcements a teacher posts to one of their classes
--
-- Written in the new SmartCampus app (Teacher > Announcements) and shown
-- only to students currently scheduled in that class (Calendar &
-- Announcements). Separate from the public website announcements (009).
--
-- Additive and idempotent: safe to run on every container start.

CREATE TABLE IF NOT EXISTS kerrfairtex.class_announcements (
    id SERIAL PRIMARY KEY,
    course_period_id INTEGER NOT NULL
        REFERENCES kerrfairtex.course_periods (course_period_id) ON DELETE CASCADE,
    staff_id INTEGER NOT NULL
        REFERENCES kerrfairtex.staff (staff_id) ON DELETE CASCADE,
    title VARCHAR(120) NOT NULL,
    body TEXT NOT NULL,
    expires_on DATE,               -- hidden from students after this day
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_class_announcements_class
ON kerrfairtex.class_announcements (course_period_id, created_at DESC);
