import 'package:material_ui/material_ui.dart';

import 'core/app_theme.dart';
import 'models/parent_portal_models.dart';
import 'models/server_config.dart';
import 'screens/home_screen.dart';
import 'screens/login_screen.dart';
import 'screens/parent_dashboard_screen.dart';
import 'services/api_service.dart';
import 'services/local_db_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const AbsensiQrPetugasApp());
}

class AbsensiQrPetugasApp extends StatelessWidget {
  const AbsensiQrPetugasApp({
    super.key,
    this.initialAuthenticated,
    this.initialRole,
    this.initialServerConfig,
    this.apiService,
  });

  final bool? initialAuthenticated;
  final AppUserRole? initialRole;
  final ServerConfig? initialServerConfig;
  final ApiService? apiService;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Absensi QR Sekolah & Pondok',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.build(),
      home: _AuthGate(
        initialAuthenticated: initialAuthenticated,
        initialRole: initialRole,
        initialServerConfig: initialServerConfig,
        apiService: apiService,
      ),
    );
  }
}

class _AuthGate extends StatefulWidget {
  const _AuthGate({
    this.initialAuthenticated,
    this.initialRole,
    this.initialServerConfig,
    this.apiService,
  });

  final bool? initialAuthenticated;
  final AppUserRole? initialRole;
  final ServerConfig? initialServerConfig;
  final ApiService? apiService;

  @override
  State<_AuthGate> createState() => _AuthGateState();
}

class _AuthGateState extends State<_AuthGate> {
  late final Future<AppUserRole?> _startupFuture;

  @override
  void initState() {
    super.initState();
    _startupFuture = _initializeApp();
  }

  Future<AppUserRole?> _initializeApp() async {
    if (widget.initialServerConfig == null) {
      await LocalDbService.instance.migrateLegacyUrls();
    }

    if (widget.initialAuthenticated == false) {
      return null;
    }

    if (widget.initialAuthenticated == true) {
      return widget.initialRole ?? AppUserRole.staff;
    }

    final service = widget.apiService ?? ApiService.instance;
    return service.resolveStartupRole();
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<AppUserRole?>(
      future: _startupFuture,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return const Scaffold(
            backgroundColor: AppTheme.backgroundWhite,
            body: Center(
              child: CircularProgressIndicator(color: AppTheme.inkPrimary),
            ),
          );
        }

        final sharedApiService = widget.apiService ?? ApiService.instance;

        if (snapshot.data == AppUserRole.parent) {
          return ParentDashboardScreen(apiService: sharedApiService);
        }

        if (snapshot.data == AppUserRole.staff) {
          return HomeScreen(apiService: sharedApiService);
        }

        return LoginScreen(
          initialServerConfig: widget.initialServerConfig,
          apiService: sharedApiService,
        );
      },
    );
  }
}
