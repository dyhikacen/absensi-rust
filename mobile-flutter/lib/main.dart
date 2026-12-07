import 'package:material_ui/material_ui.dart';

import 'core/app_theme.dart';
import 'models/server_config.dart';
import 'screens/home_screen.dart';
import 'screens/login_screen.dart';
import 'services/api_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const AbsensiQrPetugasApp());
}

class AbsensiQrPetugasApp extends StatelessWidget {
  const AbsensiQrPetugasApp({
    super.key,
    this.initialAuthenticated,
    this.initialServerConfig,
    this.apiService,
  });

  final bool? initialAuthenticated;
  final ServerConfig? initialServerConfig;
  final ApiService? apiService;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Absensi QR Petugas',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.build(),
      home: _AuthGate(
        initialAuthenticated: initialAuthenticated,
        initialServerConfig: initialServerConfig,
        apiService: apiService,
      ),
    );
  }
}

class _AuthGate extends StatefulWidget {
  const _AuthGate({
    this.initialAuthenticated,
    this.initialServerConfig,
    this.apiService,
  });

  final bool? initialAuthenticated;
  final ServerConfig? initialServerConfig;
  final ApiService? apiService;

  @override
  State<_AuthGate> createState() => _AuthGateState();
}

class _AuthGateState extends State<_AuthGate> {
  late final Future<bool> _authFuture;

  @override
  void initState() {
    super.initState();
    _authFuture = widget.initialAuthenticated != null
        ? Future<bool>.value(widget.initialAuthenticated)
        : (widget.apiService ?? ApiService()).hasStoredToken();
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<bool>(
      future: _authFuture,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return const Scaffold(
            backgroundColor: AppTheme.backgroundWhite,
            body: Center(
              child: CircularProgressIndicator(color: AppTheme.inkPrimary),
            ),
          );
        }

        if (snapshot.data == true) {
          return HomeScreen(apiService: widget.apiService);
        }
        return LoginScreen(
          initialServerConfig: widget.initialServerConfig,
          apiService: widget.apiService,
        );
      },
    );
  }
}
