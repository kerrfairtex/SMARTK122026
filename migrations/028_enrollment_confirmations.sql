-- Migration 028: confirmation slips for continuing learners
--
-- Before the next school year, each learner already enrolled says on their
-- Home page whether they will continue here (DepEd's confirmation slip for
-- continuing learners). One answer per learner per school year; they may
-- change it while the enrollment dates are upcoming or open.
-- continuing: true = staying, false = moving to another school.
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

CREATE TABLE IF NOT EXISTS kerrfairtex.enrollment_confirmations (
    id SERIAL PRIMARY KEY,
    student_id INTEGER NOT NULL REFERENCES kerrfairtex.students(student_id) ON DELETE CASCADE,
    school_year TEXT NOT NULL,
    continuing BOOLEAN NOT NULL,
    confirmed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (student_id, school_year)
);
