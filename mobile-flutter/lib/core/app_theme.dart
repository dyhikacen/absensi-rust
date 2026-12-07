import 'package:material_ui/material_ui.dart';

class AppTheme {
  AppTheme._();

  static const Color backgroundWhite = Color(0xFFFFFFFF);
  static const Color cardSlate = Color(0xFFF8FAFC);
  static const Color inkPrimary = Color(0xFF0F172A);
  static const Color slateSecondary = Color(0xFF334155);
  static const Color borderSlate = Color(0xFFCBD5E1);
  static const Color borderLight = Color(0xFFE2E8F0);

  static const Color scanGreen = Color(0xFF15803D);
  static const Color scanAmber = Color(0xFFB45309);
  static const Color scanRed = Color(0xFFB91C1C);

  static ThemeData build() {
    return ThemeData(
      useMaterial3: true,
      scaffoldBackgroundColor: backgroundWhite,
      colorScheme: const ColorScheme.light(
        primary: inkPrimary,
        onPrimary: backgroundWhite,
        surface: backgroundWhite,
        onSurface: inkPrimary,
        secondary: slateSecondary,
        onSecondary: backgroundWhite,
        error: scanRed,
        onError: backgroundWhite,
      ),
      appBarTheme: const AppBarTheme(
        backgroundColor: backgroundWhite,
        foregroundColor: inkPrimary,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        shape: Border(
          bottom: BorderSide(color: borderSlate, width: 1),
        ),
        titleTextStyle: TextStyle(
          color: inkPrimary,
          fontSize: 18,
          fontWeight: FontWeight.w700,
          letterSpacing: -0.2,
        ),
      ),
      cardTheme: const CardThemeData(
        color: cardSlate,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.all(Radius.circular(4)),
          side: BorderSide(color: borderSlate, width: 1),
        ),
      ),
      inputDecorationTheme: const InputDecorationTheme(
        filled: true,
        fillColor: backgroundWhite,
        contentPadding: EdgeInsets.symmetric(horizontal: 14, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.all(Radius.circular(4)),
          borderSide: BorderSide(color: borderSlate, width: 1),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.all(Radius.circular(4)),
          borderSide: BorderSide(color: borderSlate, width: 1),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.all(Radius.circular(4)),
          borderSide: BorderSide(color: inkPrimary, width: 1.5),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.all(Radius.circular(4)),
          borderSide: BorderSide(color: scanRed, width: 1),
        ),
        labelStyle: TextStyle(color: slateSecondary, fontSize: 14),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: inkPrimary,
          foregroundColor: backgroundWhite,
          elevation: 0,
          minimumSize: const Size.fromHeight(48),
          shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.all(Radius.circular(4)),
          ),
          textStyle: const TextStyle(
            fontSize: 14,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: inkPrimary,
          backgroundColor: backgroundWhite,
          elevation: 0,
          minimumSize: const Size.fromHeight(48),
          side: const BorderSide(color: borderSlate, width: 1),
          shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.all(Radius.circular(4)),
          ),
          textStyle: const TextStyle(
            fontSize: 14,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
    );
  }
}
