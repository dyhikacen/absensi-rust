mod auth;
mod error;
mod handlers;
mod models;

use std::env;
use std::time::Duration;

use axum::Router;
use axum::http::{Method, header};
use axum::routing::{get, post};
use sqlx::mysql::MySqlPoolOptions;
use tower_http::cors::{Any, CorsLayer};
use tower_http::trace::TraceLayer;
use tracing_subscriber::EnvFilter;

use crate::models::AppState;

fn optional_non_empty_env(key: &str) -> Option<String> {
    env::var(key)
        .ok()
        .map(|val| val.trim().to_string())
        .filter(|val| !val.is_empty())
}

fn parse_env_or<T>(key: &str, default: T) -> Result<T, String>
where
    T: std::str::FromStr,
{
    match env::var(key) {
        Ok(raw) if !raw.trim().is_empty() => raw
            .trim()
            .parse::<T>()
            .map_err(|_| format!("Environment variable {key} tidak valid")),
        _ => Ok(default),
    }
}

#[tokio::main]
async fn main() -> Result<(), Box<dyn std::error::Error>> {
    let _ = dotenvy::dotenv();

    let env_filter = EnvFilter::try_from_default_env()
        .unwrap_or_else(|_| EnvFilter::new("engine_rust=info,tower_http=info"));
    tracing_subscriber::fmt().with_env_filter(env_filter).init();

    let server_host = optional_non_empty_env("SERVER_HOST").unwrap_or_else(|| "127.0.0.1".to_string());
    let server_port = parse_env_or::<u16>("SERVER_PORT", 3000)?;
    let bind_addr = format!("{server_host}:{server_port}");

    let database_url = optional_non_empty_env("DATABASE_URL")
        .ok_or("Environment variable DATABASE_URL wajib diisi")?;
    let jwt_secret = optional_non_empty_env("JWT_SECRET")
        .ok_or("Environment variable JWT_SECRET wajib diisi")?;
    if jwt_secret.len() < 16 {
        return Err("JWT_SECRET minimal harus 16 karakter".into());
    }

    let jwt_issuer = optional_non_empty_env("JWT_ISSUER");
    let jwt_audience = optional_non_empty_env("JWT_AUDIENCE");

    let max_connections = parse_env_or::<u32>("DB_MAX_CONNECTIONS", 10)?;
    let min_connections = parse_env_or::<u32>("DB_MIN_CONNECTIONS", 2)?;
    let acquire_timeout_secs = parse_env_or::<u64>("DB_ACQUIRE_TIMEOUT_SECS", 3)?;
    let max_batch_size = parse_env_or::<usize>("MAX_BATCH_SIZE", 500)?;

    let pool = MySqlPoolOptions::new()
        .max_connections(max_connections)
        .min_connections(min_connections.min(max_connections))
        .acquire_timeout(Duration::from_secs(acquire_timeout_secs))
        .connect(&database_url)
        .await?;

    let state = AppState {
        pool,
        jwt_secret,
        jwt_issuer,
        jwt_audience,
        max_batch_size,
    };

    let cors = CorsLayer::new()
        .allow_origin(Any)
        .allow_methods([Method::GET, Method::POST, Method::OPTIONS])
        .allow_headers([header::AUTHORIZATION, header::CONTENT_TYPE, header::ACCEPT]);

    let app = Router::new()
        .route("/api/v1/health", get(handlers::health_check))
        .route("/api/v1/scan", post(handlers::scan_single))
        .route("/api/v1/scan/batch", post(handlers::scan_batch))
        .layer(TraceLayer::new_for_http())
        .layer(cors)
        .with_state(state);

    let listener = tokio::net::TcpListener::bind(&bind_addr).await?;
    tracing::info!(address = %bind_addr, "engine-rust listening");

    axum::serve(listener, app).await?;
    Ok(())
}
