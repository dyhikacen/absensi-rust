class ServerConfig {
  const ServerConfig({
    required this.laravelBaseUrl,
    required this.rustBaseUrl,
  });

  static const String productionBaseUrl = 'https://absensi.satrio-portofolio.online';

  static const String defaultLaravelUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: productionBaseUrl,
  );

  static const String defaultRustUrl = String.fromEnvironment(
    'RUST_BASE_URL',
    defaultValue: productionBaseUrl,
  );

  factory ServerConfig.defaults() {
    return const ServerConfig(
      laravelBaseUrl: defaultLaravelUrl,
      rustBaseUrl: defaultRustUrl,
    );
  }

  final String laravelBaseUrl;
  final String rustBaseUrl;

  String get normalizedLaravelBaseUrl => sanitizeUrl(laravelBaseUrl);

  String get normalizedRustBaseUrl => sanitizeUrl(rustBaseUrl);

  /// Uses [rustBaseUrl] when specified (or falls back to [laravelBaseUrl]
  /// when empty so all routes go through Nginx Reverse Proxy).
  String get effectiveScanBaseUrl {
    final sanitizedRust = normalizedRustBaseUrl;
    if (sanitizedRust.isNotEmpty) {
      return sanitizedRust;
    }
    return normalizedLaravelBaseUrl;
  }

  /// Trims whitespace and removes any trailing slashes from [raw].
  static String sanitizeUrl(String raw) {
    var value = raw.trim();
    while (value.endsWith('/')) {
      value = value.substring(0, value.length - 1);
    }
    return value;
  }

  /// Safely joins [baseUrl] and [endpointPath] without producing double slashes.
  static Uri buildEndpointUri(String baseUrl, String endpointPath) {
    final cleanBase = sanitizeUrl(baseUrl);
    final cleanPath = endpointPath.trim().startsWith('/')
        ? endpointPath.trim()
        : '/${endpointPath.trim()}';
    return Uri.parse('$cleanBase$cleanPath');
  }

  /// Detects legacy local/dev URLs that must be auto-migrated to production HTTPS.
  static bool isLegacyLocalUrl(String? rawUrl) {
    if (rawUrl == null) {
      return false;
    }
    final normalized = sanitizeUrl(rawUrl).toLowerCase();
    if (normalized.isEmpty) {
      return false;
    }

    if (normalized.contains('192.168.') ||
        normalized.contains('127.0.0.1') ||
        normalized.contains('10.0.2.2') ||
        normalized.contains('localhost') ||
        normalized.contains(':8000') ||
        normalized.contains(':3000')) {
      return true;
    }

    return false;
  }

  /// Validates that [rawUrl] is an http/https URL with a valid host.
  static bool isValidHttpUrl(String rawUrl) {
    final cleaned = sanitizeUrl(rawUrl);
    final parsed = Uri.tryParse(cleaned);
    if (parsed == null) {
      return false;
    }
    return (parsed.scheme == 'http' || parsed.scheme == 'https') &&
        parsed.host.trim().isNotEmpty;
  }
}
