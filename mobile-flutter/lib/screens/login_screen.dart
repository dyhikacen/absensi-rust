import 'package:material_ui/material_ui.dart';

import '../core/app_theme.dart';
import '../models/server_config.dart';
import '../services/api_service.dart';
import '../services/local_db_service.dart';
import 'home_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({
    super.key,
    this.initialNotice,
    this.apiService,
    this.initialServerConfig,
  });

  final String? initialNotice;
  final ApiService? apiService;
  final ServerConfig? initialServerConfig;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();

  late final ApiService _apiService;
  late ServerConfig _serverConfig;

  bool _isLoading = false;
  bool _obscurePassword = true;
  String? _errorMessage;
  String _loadingStepText = 'Masuk';
  int _secretTapCount = 0;
  DateTime? _lastSecretTapAt;

  @override
  void initState() {
    super.initState();
    _apiService = widget.apiService ?? ApiService.instance;
    _errorMessage = widget.initialNotice;
    _serverConfig = widget.initialServerConfig ?? ServerConfig.defaults();

    if (widget.initialServerConfig == null) {
      _loadSavedServerConfig();
    }
  }

  Future<void> _loadSavedServerConfig() async {
    final config = await LocalDbService.instance.getServerConfig();
    if (!mounted) {
      return;
    }
    setState(() {
      _serverConfig = config;
    });
  }

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  void _handleHeaderTap() {
    final now = DateTime.now();
    if (_lastSecretTapAt != null &&
        now.difference(_lastSecretTapAt!) > const Duration(seconds: 2)) {
      _secretTapCount = 0;
    }
    _lastSecretTapAt = now;
    _secretTapCount += 1;

    if (_secretTapCount >= 5) {
      _secretTapCount = 0;
      _openAdvancedServerDialog();
    }
  }

  Future<void> _openAdvancedServerDialog() async {
    final dialogFormKey = GlobalKey<FormState>();
    final laravelController =
        TextEditingController(text: _serverConfig.normalizedLaravelBaseUrl);
    final rustController =
        TextEditingController(text: _serverConfig.normalizedRustBaseUrl);

    final updated = await showDialog<ServerConfig>(
      context: context,
      builder: (ctx) {
        return AlertDialog(
          backgroundColor: AppTheme.backgroundWhite,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(4),
            side: const BorderSide(color: AppTheme.borderSlate, width: 1),
          ),
          title: const Text(
            'Pengaturan Server (Lanjutan)',
            style: TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.w700,
              color: AppTheme.inkPrimary,
            ),
          ),
          content: SingleChildScrollView(
            child: Form(
              key: dialogFormKey,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text(
                    'Hanya ubah untuk debugging/darurat. Secara default terhubung ke server produksi HTTPS.',
                    style: TextStyle(
                      fontSize: 12,
                      color: AppTheme.slateSecondary,
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: laravelController,
                    keyboardType: TextInputType.url,
                    decoration: const InputDecoration(
                      labelText: 'Base URL Laravel',
                      hintText: ServerConfig.productionBaseUrl,
                    ),
                    validator: (value) {
                      if (!ServerConfig.isValidHttpUrl(value ?? '')) {
                        return 'Masukkan URL http:// atau https:// yang valid.';
                      }
                      return null;
                    },
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: rustController,
                    keyboardType: TextInputType.url,
                    decoration: const InputDecoration(
                      labelText: 'Base URL Rust Engine',
                      hintText: ServerConfig.productionBaseUrl,
                      helperText: 'Kosongkan untuk memakai Base URL Laravel.',
                    ),
                    validator: (value) {
                      final trimmed = value?.trim() ?? '';
                      if (trimmed.isNotEmpty &&
                          !ServerConfig.isValidHttpUrl(trimmed)) {
                        return 'Kosongkan atau masukkan URL http/https valid.';
                      }
                      return null;
                    },
                  ),
                  const SizedBox(height: 10),
                  OutlinedButton(
                    onPressed: () {
                      laravelController.text = ServerConfig.productionBaseUrl;
                      rustController.text = ServerConfig.productionBaseUrl;
                    },
                    child: const Text('Reset ke Produksi'),
                  ),
                ],
              ),
            ),
          ),
          actions: [
            SizedBox(
              height: 48,
              child: OutlinedButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: const Text('Batal'),
              ),
            ),
            SizedBox(
              height: 48,
              child: ElevatedButton(
                onPressed: () {
                  if (!(dialogFormKey.currentState?.validate() ?? false)) {
                    return;
                  }
                  final cleanLaravel =
                      ServerConfig.sanitizeUrl(laravelController.text);
                  final cleanRust =
                      ServerConfig.sanitizeUrl(rustController.text);
                  Navigator.of(ctx).pop(
                    ServerConfig(
                      laravelBaseUrl: cleanLaravel,
                      rustBaseUrl:
                          cleanRust.isNotEmpty ? cleanRust : cleanLaravel,
                    ),
                  );
                },
                child: const Text('Simpan'),
              ),
            ),
          ],
        );
      },
    );

    laravelController.dispose();
    rustController.dispose();

    if (updated == null) {
      return;
    }

    if (widget.initialServerConfig == null) {
      await LocalDbService.instance.saveServerConfig(updated);
    }

    if (!mounted) {
      return;
    }

    setState(() {
      _serverConfig = updated;
    });
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMessage = null;
      _loadingStepText = 'Memverifikasi akun...';
    });

    try {
      await _apiService.login(
        config: _serverConfig,
        email: _emailController.text.trim(),
        password: _passwordController.text,
      );

      if (!mounted) {
        return;
      }

      setState(() {
        _loadingStepText = 'Mengunduh data siswa offline...';
      });

      String? syncNotice;
      try {
        await _apiService.syncOfflineCache();
      } on ApiException catch (e) {
        syncNotice = 'Login berhasil, tetapi gagal sinkronisasi cache awal: ${e.message}';
      }

      if (!mounted) {
        return;
      }

      Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => HomeScreen(
            initialNotice: syncNotice,
            apiService: _apiService,
          ),
        ),
      );
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _errorMessage = e.message;
      });
    } finally {
      if (mounted) {
        setState(() {
          _isLoading = false;
          _loadingStepText = 'Masuk';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.backgroundWhite,
      body: SafeArea(
        child: Stack(
          children: [
            Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(20),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 440),
                  child: Container(
                    padding: const EdgeInsets.all(20),
                    decoration: BoxDecoration(
                      color: AppTheme.cardSlate,
                      border: Border.all(color: AppTheme.borderSlate, width: 1),
                      borderRadius: BorderRadius.circular(4),
                    ),
                    child: Form(
                      key: _formKey,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          GestureDetector(
                            onTap: _handleHeaderTap,
                            behavior: HitTestBehavior.opaque,
                            child: const Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'PETUGAS PIKET / OSIS',
                                  style: TextStyle(
                                    fontSize: 12,
                                    fontWeight: FontWeight.w700,
                                    letterSpacing: 1.0,
                                    color: AppTheme.slateSecondary,
                                  ),
                                ),
                                SizedBox(height: 6),
                                Text(
                                  'Absensi QR Sekolah & Pondok',
                                  style: TextStyle(
                                    fontSize: 22,
                                    fontWeight: FontWeight.w700,
                                    color: AppTheme.inkPrimary,
                                  ),
                                ),
                                SizedBox(height: 4),
                                Text(
                                  'Masuk untuk mulai memindai kartu pelajar dan menyinkronkan data offline.',
                                  style: TextStyle(
                                    fontSize: 13,
                                    color: AppTheme.slateSecondary,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 20),
                          if (_errorMessage != null) ...[
                            Container(
                              padding: const EdgeInsets.all(12),
                              decoration: BoxDecoration(
                                color: AppTheme.scanRed,
                                borderRadius: BorderRadius.circular(4),
                              ),
                              child: Text(
                                _errorMessage!,
                                style: const TextStyle(
                                  color: AppTheme.backgroundWhite,
                                  fontSize: 13,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ),
                            const SizedBox(height: 16),
                          ],
                          TextFormField(
                            controller: _emailController,
                            keyboardType: TextInputType.emailAddress,
                            textInputAction: TextInputAction.next,
                            decoration: const InputDecoration(
                              labelText: 'Email Petugas',
                              hintText: 'piket@sekolah.sch.id',
                            ),
                            validator: (value) {
                              final trimmed = value?.trim() ?? '';
                              if (trimmed.isEmpty || !trimmed.contains('@')) {
                                return 'Masukkan alamat email yang valid.';
                              }
                              return null;
                            },
                          ),
                          const SizedBox(height: 12),
                          TextFormField(
                            controller: _passwordController,
                            obscureText: _obscurePassword,
                            textInputAction: TextInputAction.done,
                            onFieldSubmitted: (_) => _isLoading ? null : _submit(),
                            decoration: InputDecoration(
                              labelText: 'Password',
                              suffixIcon: SizedBox(
                                height: 48,
                                width: 48,
                                child: IconButton(
                                  onPressed: () {
                                    setState(() {
                                      _obscurePassword = !_obscurePassword;
                                    });
                                  },
                                  icon: Icon(
                                    _obscurePassword
                                        ? Icons.visibility_outlined
                                        : Icons.visibility_off_outlined,
                                    color: AppTheme.slateSecondary,
                                  ),
                                ),
                              ),
                            ),
                            validator: (value) {
                              if (value == null || value.length < 6) {
                                return 'Password minimal 6 karakter.';
                              }
                              return null;
                            },
                          ),
                          const SizedBox(height: 20),
                          ElevatedButton(
                            onPressed: _isLoading ? null : _submit,
                            child: _isLoading
                                ? Row(
                                    mainAxisAlignment: MainAxisAlignment.center,
                                    children: [
                                      const SizedBox(
                                        width: 18,
                                        height: 18,
                                        child: CircularProgressIndicator(
                                          strokeWidth: 2,
                                          color: AppTheme.backgroundWhite,
                                        ),
                                      ),
                                      const SizedBox(width: 10),
                                      Text(_loadingStepText),
                                    ],
                                  )
                                : const Text('MASUK'),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
            Positioned(
              top: 8,
              right: 8,
              child: SizedBox(
                width: 48,
                height: 48,
                child: IconButton(
                  key: const Key('advanced_server_settings_button'),
                  tooltip: 'Pengaturan Server (Lanjutan)',
                  onPressed: _isLoading ? null : _openAdvancedServerDialog,
                  icon: const Icon(
                    Icons.settings_outlined,
                    size: 18,
                    color: AppTheme.borderSlate,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
