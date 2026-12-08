import 'package:material_ui/material_ui.dart';

import '../core/app_theme.dart';
import '../models/parent_portal_models.dart';
import '../services/api_service.dart';
import 'login_screen.dart';

class ParentDashboardScreen extends StatefulWidget {
  const ParentDashboardScreen({
    super.key,
    this.apiService,
    this.initialDashboard,
  });

  final ApiService? apiService;
  final ParentDashboardData? initialDashboard;

  @override
  State<ParentDashboardScreen> createState() => _ParentDashboardScreenState();
}

class _ParentDashboardScreenState extends State<ParentDashboardScreen> {
  static const Map<int, String> _monthNames = {
    1: 'Januari',
    2: 'Februari',
    3: 'Maret',
    4: 'April',
    5: 'Mei',
    6: 'Juni',
    7: 'Juli',
    8: 'Agustus',
    9: 'September',
    10: 'Oktober',
    11: 'November',
    12: 'Desember',
  };

  late final ApiService _apiService;

  ParentStudentProfile? _activeChild;
  List<ParentStudentProfile> _savedChildren = const [];
  ParentDashboardData? _dashboard;

  late int _selectedMonth;
  late int _selectedYear;

  bool _isLoading = true;
  bool _isOfflineMode = false;
  bool _isAuthExpired = false;
  String? _bannerMessage;

  @override
  void initState() {
    super.initState();
    _apiService = widget.apiService ?? ApiService.instance;
    final now = DateTime.now();
    _selectedMonth = widget.initialDashboard?.period.month ?? now.month;
    _selectedYear = widget.initialDashboard?.period.year ?? now.year;
    _dashboard = widget.initialDashboard;
    _bootstrapDashboard();
  }

  Future<void> _bootstrapDashboard() async {
    final activeChild = await _apiService.getActiveChildProfile();
    final savedChildren = await _apiService.getSavedChildren();
    final cached = widget.initialDashboard ??
        await _apiService.loadCachedParentDashboard(
          month: _selectedMonth,
          year: _selectedYear,
        );

    if (!mounted) {
      return;
    }

    setState(() {
      _activeChild = activeChild ?? cached?.student;
      _savedChildren = savedChildren;
      if (_dashboard == null && cached != null) {
        _dashboard = cached;
      }
      _isLoading = _dashboard == null;
    });

    await _fetchDashboard(showLoader: _dashboard == null);
  }

  Future<void> _fetchDashboard({bool showLoader = false}) async {
    if (showLoader && mounted) {
      setState(() {
        _isLoading = true;
      });
    }

    try {
      final data = await _apiService.fetchParentDashboard(
        month: _selectedMonth,
        year: _selectedYear,
      );
      final savedChildren = await _apiService.getSavedChildren();
      final activeChild = await _apiService.getActiveChildProfile();

      if (!mounted) {
        return;
      }

      setState(() {
        _dashboard = data;
        _activeChild = activeChild ?? data.student;
        _savedChildren = savedChildren;
        _isLoading = false;
        _isOfflineMode = false;
        _isAuthExpired = false;
        _bannerMessage = null;
      });
    } on ParentAuthExpiredException catch (e) {
      final cached = await _apiService.loadCachedParentDashboard(
        month: _selectedMonth,
        year: _selectedYear,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _dashboard ??= cached;
        _isLoading = false;
        _isOfflineMode = false;
        _isAuthExpired = true;
        _bannerMessage = e.message;
      });
    } on ParentOfflineException catch (e) {
      final cached = await _apiService.loadCachedParentDashboard(
        month: _selectedMonth,
        year: _selectedYear,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _dashboard ??= cached;
        _isLoading = false;
        _isOfflineMode = true;
        _isAuthExpired = false;
        _bannerMessage = cached != null
            ? '${e.message} Menampilkan data tersimpan terakhir.'
            : e.message;
      });
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _isLoading = false;
        _bannerMessage = e.message;
      });
    }
  }

  Future<void> _onPeriodChanged({int? month, int? year}) async {
    setState(() {
      if (month != null) {
        _selectedMonth = month;
      }
      if (year != null) {
        _selectedYear = year;
      }
      _bannerMessage = null;
    });
    await _fetchDashboard(showLoader: true);
  }

  Future<void> _openAddChildLogin() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        builder: (_) => LoginScreen(
          apiService: _apiService,
          initialRole: AppUserRole.parent,
          addingChildAccount: true,
        ),
      ),
    );
    if (!mounted) {
      return;
    }
    await _bootstrapDashboard();
  }

  Future<void> _openChildSwitcherSheet() async {
    final savedChildren = await _apiService.getSavedChildren();
    if (!mounted) {
      return;
    }

    final currentNis = _activeChild?.nis ?? _dashboard?.student.nis;

    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: AppTheme.backgroundWhite,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(6)),
        side: BorderSide(color: AppTheme.borderSlate, width: 1),
      ),
      builder: (ctx) {
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text(
                  'Daftar Akun Anak Tersimpan',
                  style: TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w700,
                    color: AppTheme.inkPrimary,
                  ),
                ),
                const SizedBox(height: 4),
                const Text(
                  'Pilih anak yang ingin dipantau atau tambahkan akun anak lainnya.',
                  style: TextStyle(
                    fontSize: 12,
                    color: AppTheme.slateSecondary,
                  ),
                ),
                const SizedBox(height: 12),
                ...savedChildren.map((child) {
                  final isCurrent = child.nis == currentNis;
                  return Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: InkWell(
                      onTap: isCurrent
                          ? () => Navigator.of(ctx).pop()
                          : () async {
                              Navigator.of(ctx).pop();
                              await _switchChild(child.nis);
                            },
                      child: Container(
                        constraints: const BoxConstraints(minHeight: 56),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 10,
                        ),
                        decoration: BoxDecoration(
                          color: isCurrent
                              ? AppTheme.inkPrimary
                              : AppTheme.cardSlate,
                          border: Border.all(
                            color: isCurrent
                                ? AppTheme.inkPrimary
                                : AppTheme.borderSlate,
                            width: 1,
                          ),
                          borderRadius: BorderRadius.circular(4),
                        ),
                        child: Row(
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    child.name,
                                    style: TextStyle(
                                      fontSize: 14,
                                      fontWeight: FontWeight.w700,
                                      color: isCurrent
                                          ? AppTheme.backgroundWhite
                                          : AppTheme.inkPrimary,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    'NIS ${child.nis} • Kelas ${child.className} • ${child.studentTypeLabel}',
                                    style: TextStyle(
                                      fontSize: 12,
                                      color: isCurrent
                                          ? AppTheme.borderLight
                                          : AppTheme.slateSecondary,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 8,
                                vertical: 4,
                              ),
                              decoration: BoxDecoration(
                                color: AppTheme.backgroundWhite,
                                borderRadius: BorderRadius.circular(3),
                                border: Border.all(
                                  color: AppTheme.borderSlate,
                                  width: 1,
                                ),
                              ),
                              child: Text(
                                isCurrent ? 'AKTIF' : 'PILIH',
                                style: const TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                  color: AppTheme.inkPrimary,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  );
                }),
                const SizedBox(height: 4),
                OutlinedButton.icon(
                  onPressed: () {
                    Navigator.of(ctx).pop();
                    _openAddChildLogin();
                  },
                  icon: const Icon(Icons.person_add_alt_1, size: 18),
                  label: const Text('Tambah Akun Anak'),
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  Future<void> _switchChild(String nis) async {
    try {
      await _apiService.switchActiveChild(nis);
      final activeChild = await _apiService.getActiveChildProfile();
      final cached = await _apiService.loadCachedParentDashboard(
        month: _selectedMonth,
        year: _selectedYear,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _activeChild = activeChild;
        _dashboard = cached;
        _bannerMessage = null;
        _isOfflineMode = false;
        _isAuthExpired = false;
      });
      await _fetchDashboard(showLoader: cached == null);
    } on ParentAuthExpiredException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _isAuthExpired = true;
        _bannerMessage = e.message;
      });
    }
  }

  Future<void> _handleLogout() async {
    final children = await _apiService.getSavedChildren();
    if (!mounted) {
      return;
    }

    if (children.length <= 1) {
      final confirmed = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          backgroundColor: AppTheme.backgroundWhite,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(4),
            side: const BorderSide(color: AppTheme.borderSlate, width: 1),
          ),
          title: const Text(
            'Keluar Portal Orang Tua',
            style: TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.w700,
              color: AppTheme.inkPrimary,
            ),
          ),
          content: const Text(
            'Sesi pantau anak akan diakhiri pada perangkat ini.',
            style: TextStyle(fontSize: 13, color: AppTheme.slateSecondary),
          ),
          actions: [
            SizedBox(
              height: 44,
              child: OutlinedButton(
                onPressed: () => Navigator.of(ctx).pop(false),
                child: const Text('Batal'),
              ),
            ),
            SizedBox(
              height: 44,
              child: ElevatedButton(
                onPressed: () => Navigator.of(ctx).pop(true),
                child: const Text('Keluar'),
              ),
            ),
          ],
        ),
      );

      if (confirmed != true) {
        return;
      }

      await _apiService.parentLogout(allAccounts: true);
      if (!mounted) {
        return;
      }
      Navigator.of(context).pushAndRemoveUntil(
        MaterialPageRoute<void>(
          builder: (_) => LoginScreen(
            apiService: _apiService,
            initialRole: AppUserRole.parent,
          ),
        ),
        (_) => false,
      );
      return;
    }

    final choice = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppTheme.backgroundWhite,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(4),
          side: const BorderSide(color: AppTheme.borderSlate, width: 1),
        ),
        title: const Text(
          'Keluar dari Akun Anak',
          style: TextStyle(
            fontSize: 16,
            fontWeight: FontWeight.w700,
            color: AppTheme.inkPrimary,
          ),
        ),
        content: Text(
          'Anda menyimpan ${children.length} akun anak di perangkat ini. Pilih akun yang akan dikeluarkan.',
          style: const TextStyle(fontSize: 13, color: AppTheme.slateSecondary),
        ),
        actions: [
          SizedBox(
            height: 44,
            child: OutlinedButton(
              onPressed: () => Navigator.of(ctx).pop('cancel'),
              child: const Text('Batal'),
            ),
          ),
          SizedBox(
            height: 44,
            child: OutlinedButton(
              onPressed: () => Navigator.of(ctx).pop('current'),
              child: const Text('Keluar Anak Ini'),
            ),
          ),
          SizedBox(
            height: 44,
            child: ElevatedButton(
              onPressed: () => Navigator.of(ctx).pop('all'),
              child: const Text('Keluar Semua'),
            ),
          ),
        ],
      ),
    );

    if (choice == 'current') {
      final nextActive = await _apiService.parentLogout(
        nis: _activeChild?.nis,
        allAccounts: false,
      );
      if (!mounted) {
        return;
      }
      if (nextActive == null) {
        Navigator.of(context).pushAndRemoveUntil(
          MaterialPageRoute<void>(
            builder: (_) => LoginScreen(
              apiService: _apiService,
              initialRole: AppUserRole.parent,
            ),
          ),
          (_) => false,
        );
        return;
      }
      await _bootstrapDashboard();
    } else if (choice == 'all') {
      await _apiService.parentLogout(allAccounts: true);
      if (!mounted) {
        return;
      }
      Navigator.of(context).pushAndRemoveUntil(
        MaterialPageRoute<void>(
          builder: (_) => LoginScreen(
            apiService: _apiService,
            initialRole: AppUserRole.parent,
          ),
        ),
        (_) => false,
      );
    }
  }

  List<int> _yearOptions() {
    final currentYear = DateTime.now().year;
    return [currentYear - 1, currentYear, currentYear + 1];
  }

  @override
  Widget build(BuildContext context) {
    final student = _dashboard?.student ??
        _activeChild ??
        const ParentStudentProfile(
          nis: '-',
          name: 'Memuat Data Siswa...',
          className: '-',
          studentType: 'reguler',
        );

    return Scaffold(
      backgroundColor: AppTheme.backgroundWhite,
      appBar: AppBar(
        title: const Text('Pantau Kehadiran Anak'),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 10),
            child: Center(
              child: SizedBox(
                height: 44,
                child: TextButton.icon(
                  key: const Key('parent_logout_button'),
                  onPressed: _handleLogout,
                  icon: const Icon(
                    Icons.logout,
                    size: 18,
                    color: AppTheme.inkPrimary,
                  ),
                  label: const Text(
                    'Keluar',
                    style: TextStyle(
                      color: AppTheme.inkPrimary,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppTheme.inkPrimary,
          onRefresh: () => _fetchDashboard(showLoader: false),
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(16),
            children: [
              if (_bannerMessage != null) ...[
                _BannerNotice(
                  message: _bannerMessage!,
                  isError: _isAuthExpired || !_isOfflineMode,
                  actionLabel: _isAuthExpired ? 'Login Ulang' : 'Muat Ulang',
                  onAction: _isAuthExpired
                      ? () async {
                          await _apiService.parentLogout(nis: _activeChild?.nis);
                          if (!context.mounted) {
                            return;
                          }
                          Navigator.of(context).pushAndRemoveUntil(
                            MaterialPageRoute<void>(
                              builder: (_) => LoginScreen(
                                apiService: _apiService,
                                initialRole: AppUserRole.parent,
                              ),
                            ),
                            (_) => false,
                          );
                        }
                      : () => _fetchDashboard(showLoader: true),
                ),
                const SizedBox(height: 14),
              ],
              _StudentHeaderCard(
                student: student,
                savedChildrenCount: _savedChildren.length,
                onSwitchOrAddTap: _openChildSwitcherSheet,
                onAddTap: _openAddChildLogin,
              ),
              const SizedBox(height: 14),
              if (_isLoading && _dashboard == null) ...[
                Container(
                  padding: const EdgeInsets.symmetric(vertical: 48),
                  decoration: BoxDecoration(
                    color: AppTheme.cardSlate,
                    border: Border.all(color: AppTheme.borderSlate, width: 1),
                    borderRadius: BorderRadius.circular(4),
                  ),
                  child: const Center(
                    child: Column(
                      children: [
                        CircularProgressIndicator(color: AppTheme.inkPrimary),
                        SizedBox(height: 12),
                        Text(
                          'Memuat data kehadiran anak...',
                          style: TextStyle(
                            fontSize: 13,
                            color: AppTheme.slateSecondary,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ] else if (_dashboard != null) ...[
                _TodayHeroCard(today: _dashboard!.today),
                const SizedBox(height: 14),
                _MonthlySummarySection(
                  selectedMonth: _selectedMonth,
                  selectedYear: _selectedYear,
                  monthNames: _monthNames,
                  yearOptions: _yearOptions(),
                  summary: _dashboard!.summary,
                  onMonthChanged: (value) {
                    if (value != null && value != _selectedMonth) {
                      _onPeriodChanged(month: value);
                    }
                  },
                  onYearChanged: (value) {
                    if (value != null && value != _selectedYear) {
                      _onPeriodChanged(year: value);
                    }
                  },
                ),
                const SizedBox(height: 16),
                _HistorySection(histories: _dashboard!.histories),
              ] else ...[
                Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    color: AppTheme.cardSlate,
                    border: Border.all(color: AppTheme.borderSlate, width: 1),
                    borderRadius: BorderRadius.circular(4),
                  ),
                  child: Column(
                    children: [
                      const Text(
                        'Data kehadiran belum dapat dimuat.',
                        style: TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                          color: AppTheme.inkPrimary,
                        ),
                      ),
                      const SizedBox(height: 12),
                      SizedBox(
                        width: double.infinity,
                        child: OutlinedButton(
                          onPressed: () => _fetchDashboard(showLoader: true),
                          child: const Text('Coba Muat Ulang'),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _BannerNotice extends StatelessWidget {
  const _BannerNotice({
    required this.message,
    required this.isError,
    required this.actionLabel,
    required this.onAction,
  });

  final String message;
  final bool isError;
  final String actionLabel;
  final VoidCallback onAction;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: isError ? const Color(0xFFFEE2E2) : AppTheme.cardSlate,
        border: Border.all(
          color: isError ? AppTheme.scanRed : AppTheme.borderSlate,
          width: 1,
        ),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Row(
        children: [
          Expanded(
            child: Text(
              message,
              style: TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: isError ? const Color(0xFF991B1B) : AppTheme.inkPrimary,
              ),
            ),
          ),
          const SizedBox(width: 8),
          SizedBox(
            height: 44,
            child: TextButton(
              onPressed: onAction,
              child: Text(
                actionLabel,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: isError ? AppTheme.scanRed : AppTheme.inkPrimary,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _StudentHeaderCard extends StatelessWidget {
  const _StudentHeaderCard({
    required this.student,
    required this.savedChildrenCount,
    required this.onSwitchOrAddTap,
    required this.onAddTap,
  });

  final ParentStudentProfile student;
  final int savedChildrenCount;
  final VoidCallback onSwitchOrAddTap;
  final VoidCallback onAddTap;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppTheme.cardSlate,
        border: Border.all(color: AppTheme.borderSlate, width: 1),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Expanded(
                child: Text(
                  'PROFIL ANAK',
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                    letterSpacing: 0.8,
                    color: AppTheme.slateSecondary,
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: AppTheme.backgroundWhite,
                  border: Border.all(color: AppTheme.borderSlate, width: 1),
                  borderRadius: BorderRadius.circular(3),
                ),
                child: Text(
                  student.studentTypeLabel.toUpperCase(),
                  style: const TextStyle(
                    fontSize: 10,
                    fontWeight: FontWeight.w700,
                    color: AppTheme.slateSecondary,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            student.name,
            style: const TextStyle(
              fontSize: 20,
              fontWeight: FontWeight.w700,
              color: AppTheme.inkPrimary,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            'NIS ${student.nis} • Kelas ${student.className}',
            style: const TextStyle(
              fontFamily: 'monospace',
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: AppTheme.slateSecondary,
            ),
          ),
          const SizedBox(height: 12),
          const Divider(height: 1, color: AppTheme.borderLight),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: OutlinedButton.icon(
                    key: const Key('switch_child_button'),
                    style: OutlinedButton.styleFrom(
                      minimumSize: const Size(0, 44),
                      padding: const EdgeInsets.symmetric(horizontal: 10),
                    ),
                    onPressed: onSwitchOrAddTap,
                    icon: const Icon(Icons.people_outline, size: 18),
                    label: Text(
                      savedChildrenCount > 1
                          ? 'Ganti Anak ($savedChildrenCount)'
                          : 'Daftar Anak',
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: OutlinedButton.icon(
                    key: const Key('add_child_button'),
                    style: OutlinedButton.styleFrom(
                      minimumSize: const Size(0, 44),
                      padding: const EdgeInsets.symmetric(horizontal: 10),
                    ),
                    onPressed: onAddTap,
                    icon: const Icon(Icons.add, size: 18),
                    label: const Text(
                      'Tambah Anak',
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _TodayHeroCard extends StatelessWidget {
  const _TodayHeroCard({required this.today});

  final ParentTodayStatus today;

  @override
  Widget build(BuildContext context) {
    final status = today.normalizedStatus;

    late final Color bgColor;
    late final Color borderColor;
    late final Color headlineColor;
    late final Color subColor;
    late final IconData statusIcon;

    switch (status) {
      case 'hadir':
        bgColor = AppTheme.scanGreen;
        borderColor = AppTheme.scanGreen;
        headlineColor = AppTheme.backgroundWhite;
        subColor = AppTheme.backgroundWhite;
        statusIcon = Icons.check_circle_outline;
      case 'terlambat':
        bgColor = const Color(0xFFFEE2E2);
        borderColor = AppTheme.scanRed;
        headlineColor = const Color(0xFF991B1B);
        subColor = AppTheme.inkPrimary;
        statusIcon = Icons.schedule;
      case 'alpa':
        bgColor = AppTheme.scanRed;
        borderColor = AppTheme.scanRed;
        headlineColor = AppTheme.backgroundWhite;
        subColor = AppTheme.backgroundWhite;
        statusIcon = Icons.cancel_outlined;
      case 'izin':
      case 'sakit':
        bgColor = const Color(0xFFF1F5F9);
        borderColor = AppTheme.inkPrimary;
        headlineColor = AppTheme.inkPrimary;
        subColor = AppTheme.slateSecondary;
        statusIcon = Icons.assignment_turned_in_outlined;
      default:
        bgColor = AppTheme.backgroundWhite;
        borderColor = AppTheme.borderSlate;
        headlineColor = AppTheme.inkPrimary;
        subColor = AppTheme.slateSecondary;
        statusIcon = Icons.hourglass_empty;
    }

    final detailParts = <String>[
      if (today.date.isNotEmpty) 'Tanggal ${today.date}',
      if (status == 'terlambat' &&
          today.scanTime != null &&
          today.scanTime!.isNotEmpty)
        'Masuk pukul ${ParentTodayStatus.formatShortTime(today.scanTime!)} WIB',
      if (today.notes != null && today.notes!.trim().isNotEmpty)
        'Ket: ${today.notes!.trim()}',
      if (status == 'belum scan')
        'Menunggu pemindaian kartu QR di gerbang sekolah.',
    ];

    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: bgColor,
        border: Border.all(color: borderColor, width: 1.5),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(statusIcon, size: 18, color: headlineColor),
              const SizedBox(width: 6),
              Text(
                'STATUS HARI INI',
                style: TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 0.9,
                  color: subColor,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            today.headlineText,
            style: TextStyle(
              fontSize: 20,
              fontWeight: FontWeight.w700,
              color: headlineColor,
            ),
          ),
          if (detailParts.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              detailParts.join(' • '),
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w500,
                color: subColor,
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _MonthlySummarySection extends StatelessWidget {
  const _MonthlySummarySection({
    required this.selectedMonth,
    required this.selectedYear,
    required this.monthNames,
    required this.yearOptions,
    required this.summary,
    required this.onMonthChanged,
    required this.onYearChanged,
  });

  final int selectedMonth;
  final int selectedYear;
  final Map<int, String> monthNames;
  final List<int> yearOptions;
  final ParentMonthlySummary summary;
  final ValueChanged<int?> onMonthChanged;
  final ValueChanged<int?> onYearChanged;

  @override
  Widget build(BuildContext context) {
    final normalizedRatio =
        (summary.attendancePercentage / 100.0).clamp(0.0, 1.0);

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppTheme.backgroundWhite,
        border: Border.all(color: AppTheme.borderSlate, width: 1),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Ringkasan Statistik Bulanan',
            style: TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.w700,
              color: AppTheme.inkPrimary,
            ),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                flex: 3,
                child: DropdownButtonFormField<int>(
                  key: const Key('parent_month_dropdown'),
                  initialValue: selectedMonth,
                  decoration: const InputDecoration(
                    labelText: 'Bulan',
                    contentPadding: EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 10,
                    ),
                  ),
                  items: monthNames.entries
                      .map(
                        (entry) => DropdownMenuItem<int>(
                          value: entry.key,
                          child: Text(entry.value),
                        ),
                      )
                      .toList(),
                  onChanged: onMonthChanged,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                flex: 2,
                child: DropdownButtonFormField<int>(
                  key: const Key('parent_year_dropdown'),
                  initialValue: yearOptions.contains(selectedYear)
                      ? selectedYear
                      : yearOptions[1],
                  decoration: const InputDecoration(
                    labelText: 'Tahun',
                    contentPadding: EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 10,
                    ),
                  ),
                  items: yearOptions
                      .map(
                        (year) => DropdownMenuItem<int>(
                          value: year,
                          child: Text('$year'),
                        ),
                      )
                      .toList(),
                  onChanged: onYearChanged,
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                'Persentase Kehadiran',
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: AppTheme.slateSecondary,
                ),
              ),
              Text(
                '${summary.attendancePercentage.toStringAsFixed(1)}%',
                style: const TextStyle(
                  fontFamily: 'monospace',
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                  color: AppTheme.inkPrimary,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          ClipRRect(
            borderRadius: BorderRadius.circular(2),
            child: LinearProgressIndicator(
              value: normalizedRatio,
              minHeight: 10,
              backgroundColor: AppTheme.borderLight,
              color: AppTheme.scanGreen,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            'Total tercatat: ${summary.totalRecorded} hari • Akumulasi terlambat: ${summary.totalLateMinutes} menit',
            style: const TextStyle(
              fontSize: 12,
              color: AppTheme.slateSecondary,
            ),
          ),
          const SizedBox(height: 14),
          Row(
            children: [
              Expanded(
                child: _MetricTile(
                  label: 'Hadir',
                  value: '${summary.hadir}',
                  valueColor: AppTheme.scanGreen,
                  borderColor: AppTheme.borderSlate,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _MetricTile(
                  label: 'Terlambat',
                  value: '${summary.terlambat}',
                  valueColor: summary.terlambat > 0
                      ? AppTheme.scanRed
                      : AppTheme.inkPrimary,
                  borderColor: summary.terlambat > 0
                      ? AppTheme.scanRed
                      : AppTheme.borderSlate,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: _MetricTile(
                  label: 'Izin / Sakit',
                  value: '${summary.izinSakit}',
                  valueColor: AppTheme.slateSecondary,
                  borderColor: AppTheme.borderSlate,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _MetricTile(
                  label: 'Alpa',
                  value: '${summary.alpa}',
                  valueColor:
                      summary.alpa > 0 ? AppTheme.scanRed : AppTheme.inkPrimary,
                  borderColor:
                      summary.alpa > 0 ? AppTheme.scanRed : AppTheme.borderSlate,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _MetricTile extends StatelessWidget {
  const _MetricTile({
    required this.label,
    required this.value,
    required this.valueColor,
    required this.borderColor,
  });

  final String label;
  final String value;
  final Color valueColor;
  final Color borderColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppTheme.cardSlate,
        border: Border.all(color: borderColor, width: 1),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: AppTheme.slateSecondary,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            value,
            style: TextStyle(
              fontFamily: 'monospace',
              fontSize: 22,
              fontWeight: FontWeight.w700,
              color: valueColor,
            ),
          ),
        ],
      ),
    );
  }
}

class _HistorySection extends StatelessWidget {
  const _HistorySection({required this.histories});

  final List<ParentAttendanceHistoryItem> histories;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Riwayat Kehadiran Harian (${histories.length})',
          style: const TextStyle(
            fontSize: 16,
            fontWeight: FontWeight.w700,
            color: AppTheme.inkPrimary,
          ),
        ),
        const SizedBox(height: 10),
        if (histories.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              color: AppTheme.cardSlate,
              border: Border.all(color: AppTheme.borderSlate, width: 1),
              borderRadius: BorderRadius.circular(4),
            ),
            child: const Text(
              'Belum ada catatan kehadiran pada bulan yang dipilih.',
              textAlign: TextAlign.center,
              style: TextStyle(
                fontSize: 13,
                color: AppTheme.slateSecondary,
              ),
            ),
          )
        else
          ...histories.map((item) => _HistoryRowCard(item: item)),
      ],
    );
  }
}

class _HistoryRowCard extends StatelessWidget {
  const _HistoryRowCard({required this.item});

  final ParentAttendanceHistoryItem item;

  @override
  Widget build(BuildContext context) {
    final normalized = item.status.trim().toLowerCase();

    late final Color badgeBg;
    late final Color badgeBorder;
    late final Color badgeText;

    switch (normalized) {
      case 'hadir':
        badgeBg = const Color(0xFFDCFCE7);
        badgeBorder = AppTheme.scanGreen;
        badgeText = const Color(0xFF166534);
      case 'terlambat':
      case 'alpa':
        badgeBg = const Color(0xFFFEE2E2);
        badgeBorder = AppTheme.scanRed;
        badgeText = const Color(0xFF991B1B);
      default:
        badgeBg = const Color(0xFFF1F5F9);
        badgeBorder = AppTheme.borderSlate;
        badgeText = AppTheme.slateSecondary;
    }

    final scanInfo = item.scanTime != null && item.scanTime!.trim().isNotEmpty
        ? 'Masuk ${ParentTodayStatus.formatShortTime(item.scanTime!)} WIB${item.lateMinutes > 0 ? ' (+${item.lateMinutes} mnt)' : ''}'
        : 'Tanpa jam scan';

    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppTheme.backgroundWhite,
        border: Border.all(color: AppTheme.borderSlate, width: 1),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  '${item.dayName}, ${item.date}',
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w700,
                    color: AppTheme.inkPrimary,
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: badgeBg,
                  border: Border.all(color: badgeBorder, width: 1),
                  borderRadius: BorderRadius.circular(3),
                ),
                child: Text(
                  item.status.toUpperCase(),
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                    color: badgeText,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            '$scanInfo • ${item.method}',
            style: const TextStyle(
              fontFamily: 'monospace',
              fontSize: 12,
              color: AppTheme.slateSecondary,
            ),
          ),
          if (item.notes != null && item.notes!.trim().isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              'Keterangan: ${item.notes!.trim()}',
              style: const TextStyle(
                fontSize: 12,
                color: AppTheme.inkPrimary,
              ),
            ),
          ],
        ],
      ),
    );
  }
}
