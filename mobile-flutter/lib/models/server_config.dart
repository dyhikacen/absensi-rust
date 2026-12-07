class ServerConfig {
  const ServerConfig({
    required this.laravelBaseUrl,
    required this.rustBaseUrl,
  });

  static const String defaultLaravelUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2',
  );

  static const String defaultRustUrl = String.fromEnvironment(
    'RUST_BASE_URL',
    defaultValue: 'http://10.0.2.2:3000',
  );

  factory ServerConfig.defaults() {
    return const ServerConfig(
      laravelBaseUrl: defaultLaravelUrl,
      rustBaseUrl: defaultRustUrl,
    );
  }

  final String laravelBaseUrl;
  final String rustBaseUrl;

  String get normalizedLaravelBaseUrl => _trimTrailingSlash(laravelBaseUrl);

  /// Uses [rustBaseUrl] when specified (local sidecar dev mode),
  /// or falls back to [laravelBaseUrl] when running behind Nginx reverse proxy.
  String get effectiveScanBaseUrl {
    final trimmedRust = _trimTrailingSlash(rustBaseUrl);
    if (trimmedRust.isNotEmpty) {
      return trimmedRust;
    }
    return normalizedLaravelBaseUrl;
  }

  static String _trimTrailingSlash(String raw) {
    var value = raw.trim();
    while (value.endsWith('/')) {
      value = value.substring(0, value.length - 1);
    }
    return value;
  }
}
