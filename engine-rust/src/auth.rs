use axum::extract::{FromRef, FromRequestParts};
use axum::http::header;
use axum::http::request::Parts;
use jsonwebtoken::{Algorithm, DecodingKey, Validation, decode};
use serde::{Deserialize, Deserializer};

use crate::error::AppError;
use crate::models::AppState;

/// Authenticated user context extracted from a verified HS256 JWT Bearer token.
#[derive(Debug, Clone)]
pub struct AuthUser {
    pub user_id: u64,
    pub role: String,
}

#[derive(Debug, Deserialize)]
struct JwtClaims {
    #[serde(deserialize_with = "deserialize_sub_to_u64")]
    sub: u64,
    role: String,
    #[allow(dead_code)]
    exp: usize,
}

/// Accepts JWT `sub` whether serialized as a numeric ID (`2`) or string (`"2"`).
fn deserialize_sub_to_u64<'de, D>(deserializer: D) -> Result<u64, D::Error>
where
    D: Deserializer<'de>,
{
    #[derive(Deserialize)]
    #[serde(untagged)]
    enum SubValue {
        String(String),
        Number(u64),
    }

    match SubValue::deserialize(deserializer)? {
        SubValue::Number(id) => {
            if id == 0 {
                return Err(serde::de::Error::custom("JWT sub user ID tidak valid"));
            }
            Ok(id)
        }
        SubValue::String(raw) => {
            let parsed = raw
                .trim()
                .parse::<u64>()
                .map_err(|_| serde::de::Error::custom("JWT sub harus berupa angka user ID"))?;
            if parsed == 0 {
                return Err(serde::de::Error::custom("JWT sub user ID tidak valid"));
            }
            Ok(parsed)
        }
    }
}

/// Verifies a raw JWT string against the shared HS256 secret and allowed scan roles.
pub fn verify_jwt_token(
    token: &str,
    jwt_secret: &str,
    jwt_issuer: Option<&str>,
    jwt_audience: Option<&str>,
) -> Result<AuthUser, AppError> {
    let mut validation = Validation::new(Algorithm::HS256);
    validation.validate_exp = true;
    validation.leeway = 30;

    if let Some(issuer) = jwt_issuer.map(str::trim).filter(|s| !s.is_empty()) {
        validation.set_issuer(&[issuer]);
    }

    if let Some(audience) = jwt_audience.map(str::trim).filter(|s| !s.is_empty()) {
        validation.set_audience(&[audience]);
    } else {
        validation.validate_aud = false;
    }

    let token_data = decode::<JwtClaims>(
        token,
        &DecodingKey::from_secret(jwt_secret.as_bytes()),
        &validation,
    )
    .map_err(|_| AppError::Unauthorized("Token JWT tidak valid atau telah kedaluwarsa."))?;

    let role = token_data.claims.role.trim().to_string();
    if role != "petugas" && role != "admin" {
        return Err(AppError::ForbiddenRole(
            "Role akun tidak diizinkan mengakses endpoint pemindaian.".to_string(),
        ));
    }

    Ok(AuthUser {
        user_id: token_data.claims.sub,
        role,
    })
}

impl<S> FromRequestParts<S> for AuthUser
where
    AppState: FromRef<S>,
    S: Send + Sync,
{
    type Rejection = AppError;

    async fn from_request_parts(parts: &mut Parts, state: &S) -> Result<Self, Self::Rejection> {
        let app_state = AppState::from_ref(state);

        let auth_header = parts
            .headers
            .get(header::AUTHORIZATION)
            .and_then(|value| value.to_str().ok())
            .ok_or(AppError::Unauthorized(
                "Header Authorization Bearer wajib disertakan.",
            ))?;

        let token = auth_header
            .strip_prefix("Bearer ")
            .or_else(|| auth_header.strip_prefix("bearer "))
            .map(str::trim)
            .filter(|t| !t.is_empty())
            .ok_or(AppError::Unauthorized(
                "Format Authorization header harus 'Bearer <token>'.",
            ))?;

        verify_jwt_token(
            token,
            &app_state.jwt_secret,
            app_state.jwt_issuer.as_deref(),
            app_state.jwt_audience.as_deref(),
        )
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use chrono::{Duration, Utc};
    use jsonwebtoken::{EncodingKey, Header, encode};
    use serde::Serialize;

    #[derive(Serialize)]
    struct TestClaims<'a> {
        sub: &'a str,
        role: &'a str,
        iss: &'a str,
        aud: &'a str,
        exp: usize,
    }

    fn make_token(role: &str, exp_offset_secs: i64, secret: &str) -> Result<String, jsonwebtoken::errors::Error> {
        let exp = (Utc::now() + Duration::seconds(exp_offset_secs)).timestamp() as usize;
        let claims = TestClaims {
            sub: "2",
            role,
            iss: "absensi-qr-auth",
            aud: "absensi-qr-clients",
            exp,
        };
        encode(
            &Header::new(Algorithm::HS256),
            &claims,
            &EncodingKey::from_secret(secret.as_bytes()),
        )
    }

    #[test]
    fn allows_petugas_and_admin_tokens() -> Result<(), jsonwebtoken::errors::Error> {
        let secret = "test_secret_at_least_32_bytes_long_1234";
        let petugas_tok = make_token("petugas", 3600, secret)?;
        let admin_tok = make_token("admin", 3600, secret)?;

        let petugas = verify_jwt_token(
            &petugas_tok,
            secret,
            Some("absensi-qr-auth"),
            Some("absensi-qr-clients"),
        );
        assert!(matches!(
            petugas,
            Ok(AuthUser {
                user_id: 2,
                role: ref r
            }) if r == "petugas"
        ));

        let admin = verify_jwt_token(
            &admin_tok,
            secret,
            Some("absensi-qr-auth"),
            Some("absensi-qr-clients"),
        );
        assert!(matches!(
            admin,
            Ok(AuthUser {
                user_id: 2,
                role: ref r
            }) if r == "admin"
        ));

        Ok(())
    }

    #[test]
    fn rejects_pengurus_pondok_and_expired_tokens() -> Result<(), jsonwebtoken::errors::Error> {
        let secret = "test_secret_at_least_32_bytes_long_1234";
        let pondok_tok = make_token("pengurus_pondok", 3600, secret)?;
        let expired_tok = make_token("petugas", -120, secret)?;

        let pondok_res = verify_jwt_token(
            &pondok_tok,
            secret,
            Some("absensi-qr-auth"),
            Some("absensi-qr-clients"),
        );
        assert!(matches!(pondok_res, Err(AppError::ForbiddenRole(_))));

        let expired_res = verify_jwt_token(
            &expired_tok,
            secret,
            Some("absensi-qr-auth"),
            Some("absensi-qr-clients"),
        );
        assert!(matches!(expired_res, Err(AppError::Unauthorized(_))));

        Ok(())
    }
}
