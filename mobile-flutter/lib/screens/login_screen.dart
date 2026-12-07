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
  final _laravelUrlController = TextEditingController();
  final _rustUrlController = TextEditingController();

  late final ApiService _apiService;
  bool _isLoading = false;
  bool _obscurePassword = true;
  bool _showServerSettings = false;
  String? _errorMessage;
  String _loadingStepText = 'Masuk';

  @override
  void initState() {
    super.initState();
    _apiService = widget.apiService ?? ApiService();
    _errorMessage = widget.initialNotice;

    final defaults = widget.initialServerConfig ?? ServerConfig.defaults();
    _laravelUrlController.text = defaults.laravelBaseUrl;
    _rustUrlController.text = defaults.rustBaseUrl;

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
      _laravelUrlController.text = config.laravelBaseUrl;
      _rustUrlController.text = config.rustBaseUrl;
    });
  }

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    _laravelUrlController.dispose();
    _rustUrlController.dispose();
    super.dispose();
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

    final config = ServerConfig(
      laravelBaseUrl: _laravelUrlController.text.trim(),
      rustBaseUrl: _rustUrlController.text.trim(),
    );

    try {
      await _apiService.login(
        config: config,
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
          builder: (_) => HomeScreen(initialNotice: syncNotice),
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
        child: Center(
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
                      const Text(
                        'PETUGAS PIKET / OSIS',
                        style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 1.0,
                          color: AppTheme.slateSecondary,
                        ),
                      ),
                      const SizedBox(height: 6),
                      const Text(
                        'Absensi QR Sekolah & Pondok',
                        style: TextStyle(
                          fontSize: 22,
                          fontWeight: FontWeight.w700,
                          color: AppTheme.inkPrimary,
                        ),
                      ),
                      const SizedBox(height: 4),
                      const Text(
                        'Masuk untuk mulai memindai kartu pelajar dan menyinkronkan data offline.',
                        style: TextStyle(
                          fontSize: 13,
                          color: AppTheme.slateSecondary,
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
                      const SizedBox(height: 12),
                      OutlinedButton.icon(
                        onPressed: () {
                          setState(() {
                            _showServerSettings = !_showServerSettings;
                          });
                        },
                        icon: Icon(
                          _showServerSettings
                              ? Icons.expand_less
                              : Icons.settings_outlined,
                          size: 18,
                        ),
                        label: Text(
                          _showServerSettings
                              ? 'Sembunyikan Pengaturan URL Server'
                              : 'Pengaturan URL Server API',
                        ),
                      ),
                      if (_showServerSettings) ...[
                        const SizedBox(height: 12),
                        Container(
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: AppTheme.backgroundWhite,
                            border: Border.all(
                              color: AppTheme.borderSlate,
                              width: 1,
                            ),
                            borderRadius: BorderRadius.circular(4),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              TextFormField(
                                controller: _laravelUrlController,
                                keyboardType: TextInputType.url,
                                decoration: const InputDecoration(
                                  labelText: 'URL Server Utama (Laravel / Nginx)',
                                  hintText: 'http://10.0.2.2',
                                ),
                                validator: (value) {
                                  final v = value?.trim() ?? '';
                                  if (v.isEmpty ||
                                      (!v.startsWith('http://') &&
                                          !v.startsWith('https://'))) {
                                    return 'Harus diawali http:// atau https://';
                                  }
                                  return null;
                                },
                              ),
                              const SizedBox(height: 10),
                              TextFormField(
                                controller: _rustUrlController,
                                keyboardType: TextInputType.url,
                                decoration: const InputDecoration(
                                  labelText: 'URL Engine Rust (Opsional)',
                                  hintText: 'http://10.0.2.2:3000',
                                  helperText:
                                      'Kosongkan jika /api/v1/scan* lewat Nginx pada URL utama.',
                                  helperMaxLines: 2,
                                ),
                                validator: (value) {
                                  final v = value?.trim() ?? '';
                                  if (v.isNotEmpty &&
                                      !v.startsWith('http://') &&
                                      !v.startsWith('https://')) {
                                    return 'Kosongkan atau awali http:// / https://';
                                  }
                                  return null;
                                },
                              ),
                              const SizedBox(height: 8),
                              Row(
                                children: [
                                  Expanded(
                                    child: OutlinedButton(
                                      onPressed: () {
                                        _laravelUrlController.text =
                                            'http://10.0.2.2';
                                        _rustUrlController.text =
                                            'http://10.0.2.2:3000';
                                      },
                                      child: const Text('Mode Emulator'),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  Expanded(
                                    child: OutlinedButton(
                                      onPressed: () {
                                        _rustUrlController.clear();
                                      },
                                      child: const Text('1 URL Nginx'),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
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
      ),
    );
  }
}
