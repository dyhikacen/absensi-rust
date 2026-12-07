use chrono::{NaiveDate, NaiveTime};
use serde::{Deserialize, Serialize};
use sqlx::{FromRow, MySqlPool};

/// Shared application state cloned cheaply across Axum request handlers.
#[derive(Clone)]
pub struct AppState {
    pub pool: MySqlPool,
    pub jwt_secret: String,
    pub jwt_issuer: Option<String>,
    pub jwt_audience: Option<String>,
    pub max_batch_size: usize,
}

/// Request payload for `POST /api/v1/scan`.
#[derive(Debug, Deserialize)]
#[serde(deny_unknown_fields)]
pub struct ScanRequest {
    pub qr_token: String,
    pub client_scan_uuid: Option<String>,
    pub scanned_at: Option<String>,
}

/// Request payload for `POST /api/v1/scan/batch`.
#[derive(Debug, Deserialize)]
#[serde(deny_unknown_fields)]
pub struct BatchScanRequest {
    pub items: Vec<BatchScanItem>,
}

/// Individual offline scan record inside a batch sync request.
#[derive(Debug, Deserialize)]
#[serde(deny_unknown_fields)]
pub struct BatchScanItem {
    pub client_scan_uuid: String,
    pub qr_token: String,
    pub scanned_at: String,
}

/// Response payload for `GET /api/v1/health`.
#[derive(Debug, Serialize)]
pub struct HealthResponse {
    pub status: &'static str,
    pub service: &'static str,
    pub db_connected: bool,
    pub timestamp: String,
}

/// Summary of a student included in scan responses.
#[derive(Debug, Clone, Serialize)]
pub struct StudentSummaryDto {
    pub id: u64,
    pub nis: String,
    pub full_name: String,
    pub class_name: String,
    pub student_type: String,
}

/// Suspended student details included in `403 DENIED_SUSPENDED`.
#[derive(Debug, Clone, Serialize)]
pub struct SuspendedStudentDto {
    pub id: u64,
    pub nis: String,
    pub full_name: String,
    pub class_name: String,
    pub student_type: String,
    pub is_suspended: bool,
    pub suspension_reason: Option<String>,
}

/// Recorded attendance details returned on `200 OK` from `POST /api/v1/scan`.
#[derive(Debug, Serialize)]
pub struct RecordedAttendanceDto {
    pub id: u64,
    pub attendance_date: String,
    pub check_in_time: String,
    pub status: String,
    pub source: String,
    pub client_scan_uuid: Option<String>,
}

/// Existing attendance details returned on `409 DENIED_ALREADY_RECORDED`.
#[derive(Debug, Serialize)]
pub struct ExistingAttendanceDto {
    pub attendance_date: String,
    pub status: String,
    pub source: String,
    pub check_in_time: Option<String>,
}

/// Success response payload for `POST /api/v1/scan`.
#[derive(Debug, Serialize)]
pub struct ScanSuccessResponse {
    pub decision: &'static str,
    pub reason_code: &'static str,
    pub audio_cue: &'static str,
    pub message: String,
    pub attendance: RecordedAttendanceDto,
    pub student: StudentSummaryDto,
}

/// Summary response payload for `POST /api/v1/scan/batch`.
#[derive(Debug, Serialize)]
pub struct BatchScanResponse {
    pub status: &'static str,
    pub processed: usize,
    pub inserted: usize,
    pub skipped_duplicates: usize,
    pub errors: Vec<BatchItemError>,
}

/// Per-item error entry returned by `POST /api/v1/scan/batch`.
#[derive(Debug, Serialize)]
pub struct BatchItemError {
    pub client_scan_uuid: String,
    pub qr_token: String,
    pub reason_code: &'static str,
    pub message: String,
}

/// Database row for an active student joined with `classes`.
#[derive(Debug, FromRow)]
pub struct ActiveStudentRow {
    pub id: u64,
    pub nis: String,
    pub full_name: String,
    pub class_name: String,
    pub student_type: String,
    pub is_suspended: bool,
    pub suspension_reason: Option<String>,
}

impl ActiveStudentRow {
    pub fn to_summary(&self) -> StudentSummaryDto {
        StudentSummaryDto {
            id: self.id,
            nis: self.nis.clone(),
            full_name: self.full_name.clone(),
            class_name: self.class_name.clone(),
            student_type: self.student_type.clone(),
        }
    }

    pub fn to_suspended_dto(&self) -> SuspendedStudentDto {
        SuspendedStudentDto {
            id: self.id,
            nis: self.nis.clone(),
            full_name: self.full_name.clone(),
            class_name: self.class_name.clone(),
            student_type: self.student_type.clone(),
            is_suspended: self.is_suspended,
            suspension_reason: self.suspension_reason.clone(),
        }
    }
}

/// Database row for an existing daily attendance record.
#[derive(Debug, FromRow)]
pub struct ExistingAttendanceRow {
    pub attendance_date: NaiveDate,
    pub check_in_time: Option<NaiveTime>,
    pub status: String,
    pub source: String,
}

impl ExistingAttendanceRow {
    pub fn to_dto(&self) -> ExistingAttendanceDto {
        ExistingAttendanceDto {
            attendance_date: self.attendance_date.format("%Y-%m-%d").to_string(),
            status: self.status.clone(),
            source: self.source.clone(),
            check_in_time: self
                .check_in_time
                .map(|time| time.format("%H:%M:%S").to_string()),
        }
    }
}

/// Database row for `attendance_settings.late_threshold_time`.
#[derive(Debug, FromRow)]
pub struct LateThresholdRow {
    pub late_threshold_time: NaiveTime,
}
