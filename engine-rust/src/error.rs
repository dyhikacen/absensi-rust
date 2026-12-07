use axum::Json;
use axum::http::StatusCode;
use axum::response::{IntoResponse, Response};
use serde::Serialize;

use crate::models::{ExistingAttendanceDto, StudentSummaryDto, SuspendedStudentDto};

/// Standardized error response payload for non-2xx API outcomes.
#[derive(Debug, Serialize)]
pub struct ErrorBody {
    pub decision: &'static str,
    pub reason_code: &'static str,
    pub audio_cue: &'static str,
    pub message: String,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub existing_attendance: Option<ExistingAttendanceDto>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub student: Option<serde_json::Value>,
}

/// Application-wide error enum mapped safely to HTTP JSON responses without panics or leaks.
#[derive(Debug)]
pub enum AppError {
    Unauthorized(&'static str),
    ForbiddenRole(String),
    InvalidPayload(String),
    Unprocessable {
        reason_code: &'static str,
        message: String,
    },
    ScanDeniedInvalidQr,
    ScanDeniedSuspended {
        student: SuspendedStudentDto,
        message: String,
    },
    ScanDeniedAlreadyRecorded {
        existing_attendance: Option<ExistingAttendanceDto>,
        student: StudentSummaryDto,
        message: String,
    },
    Internal(String),
}

impl AppError {
    pub fn internal(context: impl Into<String>) -> Self {
        Self::Internal(context.into())
    }
}

impl From<sqlx::Error> for AppError {
    fn from(err: sqlx::Error) -> Self {
        tracing::error!(error = %err, "Database operation failed");
        Self::Internal("Terjadi kesalahan pada koneksi atau operasi database.".to_string())
    }
}

impl IntoResponse for AppError {
    fn into_response(self) -> Response {
        match self {
            Self::Unauthorized(msg) => {
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code: "UNAUTHORIZED",
                    audio_cue: "alert_red",
                    message: msg.to_string(),
                    existing_attendance: None,
                    student: None,
                };
                (StatusCode::UNAUTHORIZED, Json(body)).into_response()
            }
            Self::ForbiddenRole(msg) => {
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code: "FORBIDDEN_ROLE",
                    audio_cue: "alert_red",
                    message: msg,
                    existing_attendance: None,
                    student: None,
                };
                (StatusCode::FORBIDDEN, Json(body)).into_response()
            }
            Self::InvalidPayload(msg) => {
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code: "INVALID_PAYLOAD",
                    audio_cue: "alert_red",
                    message: msg,
                    existing_attendance: None,
                    student: None,
                };
                (StatusCode::BAD_REQUEST, Json(body)).into_response()
            }
            Self::Unprocessable {
                reason_code,
                message,
            } => {
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code,
                    audio_cue: "alert_red",
                    message,
                    existing_attendance: None,
                    student: None,
                };
                (StatusCode::UNPROCESSABLE_ENTITY, Json(body)).into_response()
            }
            Self::ScanDeniedInvalidQr => {
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code: "DENIED_INVALID_QR",
                    audio_cue: "alert_red",
                    message: "Kartu QR tidak ditemukan atau siswa tidak aktif.".to_string(),
                    existing_attendance: None,
                    student: Some(serde_json::Value::Null),
                };
                (StatusCode::NOT_FOUND, Json(body)).into_response()
            }
            Self::ScanDeniedSuspended { student, message } => {
                let student_json = serde_json::to_value(student).ok();
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code: "DENIED_SUSPENDED",
                    audio_cue: "alert_red",
                    message,
                    existing_attendance: None,
                    student: student_json,
                };
                (StatusCode::FORBIDDEN, Json(body)).into_response()
            }
            Self::ScanDeniedAlreadyRecorded {
                existing_attendance,
                student,
                message,
            } => {
                let student_json = serde_json::to_value(student).ok();
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code: "DENIED_ALREADY_RECORDED",
                    audio_cue: "warning",
                    message,
                    existing_attendance,
                    student: student_json,
                };
                (StatusCode::CONFLICT, Json(body)).into_response()
            }
            Self::Internal(context) => {
                tracing::error!(detail = %context, "Internal engine error");
                let body = ErrorBody {
                    decision: "DENIED",
                    reason_code: "INTERNAL_ERROR",
                    audio_cue: "alert_red",
                    message: "Terjadi kesalahan internal server.".to_string(),
                    existing_attendance: None,
                    student: None,
                };
                (StatusCode::INTERNAL_SERVER_ERROR, Json(body)).into_response()
            }
        }
    }
}
