import 'package:flutter/material.dart';

class PoruaColors {
  static const Color royalBlue = Color(0xFF1239D6);
  static const Color deepNavy = Color(0xFF0B1D42);
  static const Color skyBlue = Color(0xFF0EA5E9);
  static const Color surfaceLight = Color(0xFFF5F7FB);
  static const Color surfaceDark = Color(0xFF0B1220);
  static const Color cardDark = Color(0xFF131D31);

  static const Color success = Color(0xFF15803D);
  static const Color danger = Color(0xFFB91C1C);
  static const Color warning = Color(0xFFD97706);
  static const Color info = Color(0xFF1D4ED8);
}

ThemeData buildPoruaTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: PoruaColors.royalBlue,
    primary: PoruaColors.royalBlue,
    secondary: PoruaColors.skyBlue,
    brightness: Brightness.light,
  );

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: PoruaColors.surfaceLight,
    appBarTheme: const AppBarTheme(
      centerTitle: false,
      elevation: 0,
      backgroundColor: Colors.white,
      foregroundColor: PoruaColors.deepNavy,
      surfaceTintColor: Colors.transparent,
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: PoruaColors.royalBlue,
        foregroundColor: Colors.white,
        minimumSize: const Size.fromHeight(48),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    ),
    cardTheme: CardThemeData(
      elevation: 0,
      color: Colors.white,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(color: Colors.blueGrey.shade100),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
    ),
  );
}

ThemeData buildPoruaDarkTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: PoruaColors.royalBlue,
    primary: const Color(0xFF5B7CFA),
    secondary: PoruaColors.skyBlue,
    brightness: Brightness.dark,
  );

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: PoruaColors.surfaceDark,
    appBarTheme: const AppBarTheme(
      centerTitle: false,
      elevation: 0,
      backgroundColor: PoruaColors.cardDark,
      foregroundColor: Colors.white,
      surfaceTintColor: Colors.transparent,
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: const Color(0xFF3B63F6),
        foregroundColor: Colors.white,
        minimumSize: const Size.fromHeight(48),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    ),
    cardTheme: CardThemeData(
      elevation: 0,
      color: PoruaColors.cardDark,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(color: Colors.white.withAlpha(20)),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: PoruaColors.cardDark,
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
    ),
  );
}
