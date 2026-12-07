use axum::Json;
use axum::extract::State;
use axum::extract::rejection::JsonRejection;
use axum::http::StatusCode;
use chrono::{DateTime, FixedOffset, NaiveDate, NaiveTime, Timelike, Utc};
use sqlx::MySqlPool;
use sqlx::types::Uuid;

use crate::auth::AuthUser;
use crate::error::AppError;
use crate::models::{
    ActiveStudentRow, AppState, BatchItemError, BatchScanRequest, BatchScanResponse,
    ExistingAttendanceRow, HealthResponse, LateThresholdRow, RecordedAttendanceDto, ScanRequest,
    ScanSuccessResponse,
};

const JAKARTA_OFFSET_SECONDS: i32 = 7 * 3600;

/// Returns fixed `+07:00` (Asia/Jakarta) timezone offset safely without panicking.
fn jakarta_offset() -> Result<FixedOffset, AppError> {
    FixedOffset::east_opt(JAKARTA_OFFSET_SECONDS)
        .ok_or_else(|| AppError::internal("Konfigurasi offset zona waktu sekolah gagal"))
}

/// Converts an optional RFC3339 timestamp (or current UTC time when `None`) into local date and time (`+07:00`).
fn resolve_local_datetime(
    scanned_at: Option<&str>,
) -> Result<(NaiveDate, NaiveTime), AppError> {
    let offset = jakarta_offset()?;
    let local_dt = match scanned_at {
        Some(raw) => {
            let trimmed = raw.trim();
            if trimmed.is_empty() {
                return Err(AppError::InvalidPayload(
                    "Field scanned_at tidak boleh string kosong.".to_string(),
                ));
            }
            let parsed = DateTime::parse_from_rfc3339(trimmed).map_err(|_| {
                AppError::InvalidPayload(
                    "Format scanned_at wajib ISO 8601 / RFC 3339 yang valid.".to_string(),
                )
            })?;
            parsed.with_timezone(&offset)
        }
        None => Utc::now().with_timezone(&offset),
    };

    let clean_time = NaiveTime::from_hms_opt(local_dt.hour(), local_dt.minute(), local_dt.second())
        .ok_or_else(|| AppError::internal("Gagal mengekstrak jam masuk lokal"))?;

    Ok((local_dt.date_naive(), clean_time))
}

/// Validates and normalizes `client_scan_uuid` when supplied.
fn validate_uuid_string(raw: &str) -> Result<String, AppError> {
    let trimmed = raw.trim();
    if trimmed.is_empty() || trimmed.len() > 64 {
        return Err(AppError::InvalidPayload(
            "client_scan_uuid harus berupa UUID yang valid (maks 64 karakter).".to_string(),
        ));
    }
    Uuid::parse_str(trimmed).map_err(|_| {
        AppError::InvalidPayload("Format client_scan_uuid wajib UUID v4 yang valid.".to_string())
    })?;
    Ok(trimmed.to_string())
}

/// Validates `qr_token` input string.
fn validate_qr_token(raw: &str) -> Result<String, AppError> {
    let trimmed = raw.trim();
    if trimmed.is_empty() || trimmed.len() > 64 {
        return Err(AppError::InvalidPayload(
            "qr_token wajib diisi (1-64 karakter).".to_string(),
        ));
    }
    Ok(trimmed.to_string())
}

/// Fetches active student joined with class name.
async fn find_active_student_by_qr(
    pool: &MySqlPool,
    qr_token: &str,
) -> Result<Option<ActiveStudentRow>, AppError> {
    let student = sqlx::query_as::<_, ActiveStudentRow>(
        r#"
        SELECT
            s.id,
            s.nis,
            s.full_name,
            c.name AS class_name,
            CAST(s.student_type AS CHAR) AS student_type,
            s.is_suspended,
            s.suspension_reason
        FROM students s
        INNER JOIN classes c ON c.id = s.class_id
        WHERE s.qr_token = ? AND s.is_active = 1
        LIMIT 1
        "#,
    )
    .bind(qr_token)
    .fetch_optional(pool)
    .await?;

    Ok(student)
}

/// Fetches existing attendance record for a student on a specific date.
async fn find_attendance_for_date(
    pool: &MySqlPool,
    student_id: u64,
    attendance_date: NaiveDate,
) -> Result<Option<ExistingAttendanceRow>, AppError> {
    let row = sqlx::query_as::<_, ExistingAttendanceRow>(
        r#"
        SELECT
            attendance_date,
            check_in_time,
            CAST(status AS CHAR) AS status,
            CAST(source AS CHAR) AS source
        FROM attendances
        WHERE student_id = ? AND attendance_date = ?
        LIMIT 1
        "#,
    )
    .bind(student_id)
    .bind(attendance_date)
    .fetch_optional(pool)
    .await?;

    Ok(row)
}

/// Fetches `late_threshold_time` from `attendance_settings` with safe `07:00:00` fallback.
async fn fetch_late_threshold(pool: &MySqlPool) -> Result<NaiveTime, AppError> {
    let row = sqlx::query_as::<_, LateThresholdRow>(
        r#"
        SELECT late_threshold_time
        FROM attendance_settings
        ORDER BY id ASC
        LIMIT 1
        "#,
    )
    .fetch_optional(pool)
    .await?;

    match row {
        Some(setting) => Ok(setting.late_threshold_time),
        None => NaiveTime::from_hms_opt(7, 0, 0)
            .ok_or_else(|| AppError::internal("Default late_threshold_time tidak valid")),
    }
}

/// Checks whether an `sqlx::Error` is MySQL/MariaDB duplicate entry (error code 1062 / SQLSTATE 23000).
fn is_mysql_duplicate_key(err: &sqlx::Error) -> bool {
    match err {
        sqlx::Error::Database(db_err) => db_err.is_unique_violation(),
        _ => false,
    }
}

/// `GET /api/v1/health` — Pings MariaDB and reports engine readiness.
pub async fn health_check(State(state): State<AppState>) -> (StatusCode, Json<HealthResponse>) {
    let now_str = match jakarta_offset() {
        Ok(offset) => Utc::now().with_timezone(&offset).to_rfc3339(),
        Err(_) => Utc::now().to_rfc3339(),
    };

    match sqlx::query_scalar::<_, i32>("SELECT 1")
        .fetch_one(&state.pool)
        .await
    {
        Ok(_) => (
            StatusCode::OK,
            Json(HealthResponse {
                status: "ok",
                service: "engine-rust",
                db_connected: true,
                timestamp: now_str,
            }),
        ),
        Err(err) => {
            tracing::error!(error = %err, "Database ping failed in health_check");
            (
                StatusCode::SERVICE_UNAVAILABLE,
                Json(HealthResponse {
                    status: "degraded",
                    service: "engine-rust",
                    db_connected: false,
                    timestamp: now_str,
                }),
            )
        }
    }
}

/// `POST /api/v1/scan` — Validates and records a single QR card scan in real time.
pub async fn scan_single(
    State(state): State<AppState>,
    auth_user: AuthUser,
    payload: Result<Json<ScanRequest>, JsonRejection>,
) -> Result<Json<ScanSuccessResponse>, AppError> {
    let Json(req) = payload.map_err(|_| {
        AppError::InvalidPayload("Payload JSON tidak valid atau field tidak sesuai kontrak.".to_string())
    })?;

    let qr_token = validate_qr_token(&req.qr_token)?;
    let client_scan_uuid = match req.client_scan_uuid.as_deref() {
        Some(raw) => Some(validate_uuid_string(raw)?),
        None => None,
    };
    let (attendance_date, check_in_time) = resolve_local_datetime(req.scanned_at.as_deref())?;

    let student = find_active_student_by_qr(&state.pool, &qr_token)
        .await?
        .ok_or(AppError::ScanDeniedInvalidQr)?;

    if student.is_suspended {
        let reason_text = student
            .suspension_reason
            .as_deref()
            .map(str::trim)
            .filter(|s| !s.is_empty())
            .unwrap_or("Tidak ada keterangan skorsing.");
        return Err(AppError::ScanDeniedSuspended {
            message: format!("Siswa sedang dalam masa skorsing: {reason_text}"),
            student: student.to_suspended_dto(),
        });
    }

    if let Some(existing) =
        find_attendance_for_date(&state.pool, student.id, attendance_date).await?
    {
        return Err(AppError::ScanDeniedAlreadyRecorded {
            message: format!(
                "Siswa sudah memiliki catatan kehadiran hari ini dengan status '{}'.",
                existing.status
            ),
            existing_attendance: Some(existing.to_dto()),
            student: student.to_summary(),
        });
    }

    let late_threshold = fetch_late_threshold(&state.pool).await?;
    let (status_label, reason_code, audio_cue, message) = if check_in_time <= late_threshold {
        (
            "hadir",
            "ALLOWED_ON_TIME",
            "success",
            "Kehadiran tercatat: Tepat Waktu.".to_string(),
        )
    } else {
        (
            "telat",
            "ALLOWED_LATE",
            "warning",
            format!(
                "Kehadiran tercatat: Terlambat melewati batas jam masuk ({}).",
                late_threshold.format("%H:%M:%S")
            ),
        )
    };

    let insert_result = sqlx::query(
        r#"
        INSERT INTO attendances (
            student_id,
            attendance_date,
            check_in_time,
            status,
            source,
            verified_by,
            notes,
            client_scan_uuid,
            created_at,
            updated_at
        )
        VALUES (?, ?, ?, ?, 'rust_scan', ?, NULL, ?, NOW(), NOW())
        "#,
    )
    .bind(student.id)
    .bind(attendance_date)
    .bind(check_in_time)
    .bind(status_label)
    .bind(auth_user.user_id)
    .bind(&client_scan_uuid)
    .execute(&state.pool)
    .await;

    let query_result = match insert_result {
        Ok(res) => res,
        Err(err) if is_mysql_duplicate_key(&err) => {
            let existing = find_attendance_for_date(&state.pool, student.id, attendance_date)
                .await
                .ok()
                .flatten();
            let message = match &existing {
                Some(row) => format!(
                    "Siswa sudah memiliki catatan kehadiran hari ini dengan status '{}'.",
                    row.status
                ),
                None => "Scan ganda terdeteksi: catatan kehadiran atau UUID sudah tersimpan."
                    .to_string(),
            };
            return Err(AppError::ScanDeniedAlreadyRecorded {
                message,
                existing_attendance: existing.map(|row| row.to_dto()),
                student: student.to_summary(),
            });
        }
        Err(err) => return Err(AppError::from(err)),
    };

    tracing::info!(
        student_id = student.id,
        status = status_label,
        verified_by = auth_user.user_id,
        role = %auth_user.role,
        "Single QR scan recorded"
    );

    Ok(Json(ScanSuccessResponse {
        decision: "ALLOWED",
        reason_code,
        audio_cue,
        message,
        attendance: RecordedAttendanceDto {
            id: query_result.last_insert_id(),
            attendance_date: attendance_date.format("%Y-%m-%d").to_string(),
            check_in_time: check_in_time.format("%H:%M:%S").to_string(),
            status: status_label.to_string(),
            source: "rust_scan".to_string(),
            client_scan_uuid,
        },
        student: student.to_summary(),
    }))
}

/// `POST /api/v1/scan/batch` — Idempotent offline queue synchronization.
pub async fn scan_batch(
    State(state): State<AppState>,
    auth_user: AuthUser,
    payload: Result<Json<BatchScanRequest>, JsonRejection>,
) -> Result<Json<BatchScanResponse>, AppError> {
    let Json(req) = payload.map_err(|_| {
        AppError::InvalidPayload("Payload batch JSON tidak valid atau field tidak sesuai kontrak.".to_string())
    })?;

    let processed = req.items.len();
    if processed == 0 {
        return Err(AppError::Unprocessable {
            reason_code: "EMPTY_BATCH",
            message: "Daftar items batch tidak boleh kosong.".to_string(),
        });
    }
    if processed > state.max_batch_size {
        return Err(AppError::Unprocessable {
            reason_code: "BATCH_SIZE_EXCEEDED",
            message: format!(
                "Jumlah item batch melebihi batas maksimum ({} item).",
                state.max_batch_size
            ),
        });
    }

    let late_threshold = fetch_late_threshold(&state.pool).await?;
    let mut inserted: usize = 0;
    let mut skipped_duplicates: usize = 0;
    let mut errors: Vec<BatchItemError> = Vec::new();

    for item in req.items {
        let client_uuid = match validate_uuid_string(&item.client_scan_uuid) {
            Ok(val) => val,
            Err(AppError::InvalidPayload(msg)) => {
                errors.push(BatchItemError {
                    client_scan_uuid: item.client_scan_uuid,
                    qr_token: item.qr_token,
                    reason_code: "INVALID_ITEM",
                    message: msg,
                });
                continue;
            }
            Err(other) => return Err(other),
        };

        let qr_token = match validate_qr_token(&item.qr_token) {
            Ok(val) => val,
            Err(AppError::InvalidPayload(msg)) => {
                errors.push(BatchItemError {
                    client_scan_uuid: client_uuid,
                    qr_token: item.qr_token,
                    reason_code: "INVALID_ITEM",
                    message: msg,
                });
                continue;
            }
            Err(other) => return Err(other),
        };

        let (attendance_date, check_in_time) =
            match resolve_local_datetime(Some(item.scanned_at.as_str())) {
                Ok(dt) => dt,
                Err(AppError::InvalidPayload(msg)) => {
                    errors.push(BatchItemError {
                        client_scan_uuid: client_uuid,
                        qr_token,
                        reason_code: "INVALID_ITEM",
                        message: msg,
                    });
                    continue;
                }
                Err(other) => return Err(other),
            };

        let uuid_exists: Option<u64> = sqlx::query_scalar(
            "SELECT id FROM attendances WHERE client_scan_uuid = ? LIMIT 1",
        )
        .bind(&client_uuid)
        .fetch_optional(&state.pool)
        .await?;

        if uuid_exists.is_some() {
            skipped_duplicates += 1;
            continue;
        }

        let Some(student) = find_active_student_by_qr(&state.pool, &qr_token).await? else {
            errors.push(BatchItemError {
                client_scan_uuid: client_uuid,
                qr_token,
                reason_code: "DENIED_INVALID_QR",
                message: "Kartu QR tidak ditemukan atau siswa tidak aktif.".to_string(),
            });
            continue;
        };

        if student.is_suspended {
            let reason_text = student
                .suspension_reason
                .as_deref()
                .map(str::trim)
                .filter(|s| !s.is_empty())
                .unwrap_or("Tidak ada keterangan skorsing.");
            errors.push(BatchItemError {
                client_scan_uuid: client_uuid,
                qr_token,
                reason_code: "DENIED_SUSPENDED",
                message: format!("Siswa sedang dalam masa skorsing: {reason_text}"),
            });
            continue;
        }

        if let Some(existing) =
            find_attendance_for_date(&state.pool, student.id, attendance_date).await?
        {
            errors.push(BatchItemError {
                client_scan_uuid: client_uuid,
                qr_token,
                reason_code: "DENIED_ALREADY_RECORDED",
                message: format!(
                    "Siswa sudah memiliki catatan kehadiran pada {} dengan status '{}'.",
                    attendance_date.format("%Y-%m-%d"),
                    existing.status
                ),
            });
            continue;
        }

        let status_label = if check_in_time <= late_threshold {
            "hadir"
        } else {
            "telat"
        };

        let insert_res = sqlx::query(
            r#"
            INSERT INTO attendances (
                student_id,
                attendance_date,
                check_in_time,
                status,
                source,
                verified_by,
                notes,
                client_scan_uuid,
                created_at,
                updated_at
            )
            VALUES (?, ?, ?, ?, 'rust_offline_sync', ?, NULL, ?, NOW(), NOW())
            "#,
        )
        .bind(student.id)
        .bind(attendance_date)
        .bind(check_in_time)
        .bind(status_label)
        .bind(auth_user.user_id)
        .bind(&client_uuid)
        .execute(&state.pool)
        .await;

        match insert_res {
            Ok(_) => {
                inserted += 1;
            }
            Err(err) if is_mysql_duplicate_key(&err) => {
                let uuid_dup: Option<u64> = sqlx::query_scalar(
                    "SELECT id FROM attendances WHERE client_scan_uuid = ? LIMIT 1",
                )
                .bind(&client_uuid)
                .fetch_optional(&state.pool)
                .await?;

                if uuid_dup.is_some() {
                    skipped_duplicates += 1;
                } else {
                    errors.push(BatchItemError {
                        client_scan_uuid: client_uuid,
                        qr_token,
                        reason_code: "DENIED_ALREADY_RECORDED",
                        message: format!(
                            "Siswa sudah tercatat pada tanggal {}.",
                            attendance_date.format("%Y-%m-%d")
                        ),
                    });
                }
            }
            Err(err) => return Err(AppError::from(err)),
        }
    }

    tracing::info!(
        verified_by = auth_user.user_id,
        role = %auth_user.role,
        processed,
        inserted,
        skipped_duplicates,
        error_count = errors.len(),
        "Offline batch scan processed"
    );

    Ok(Json(BatchScanResponse {
        status: "success",
        processed,
        inserted,
        skipped_duplicates,
        errors,
    }))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn converts_rfc3339_utc_to_jakarta_local_date_and_time() {
        // 2026-12-06T23:55:00Z == 2026-12-07 06:55:00 +07:00
        let parsed = resolve_local_datetime(Some("2026-12-06T23:55:00Z"));
        assert!(parsed.is_ok());
        if let Ok((date, time)) = parsed {
            assert_eq!(date.format("%Y-%m-%d").to_string(), "2026-12-07");
            assert_eq!(time.format("%H:%M:%S").to_string(), "06:55:00");
        }
    }

    #[test]
    fn rejects_invalid_uuid_and_empty_qr_token() {
        assert!(validate_uuid_string("not-a-uuid").is_err());
        assert!(validate_uuid_string("550e8400-e29b-41d4-a716-446655440000").is_ok());
        assert!(validate_qr_token("   ").is_err());
        assert!(validate_qr_token("TEST_QR_PONDOK_01").is_ok());
    }
}
