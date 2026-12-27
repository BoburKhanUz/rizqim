import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// The Rizqim theme for the partner's phone: used behind a counter, in a hurry, with one hand. Buttons and icon
/// buttons are at least 48 px, primary actions 56 px high (the courier app's sizes: one habit for both apps).
ThemeData partnerTheme(ThemeData base) => base.copyWith(
  iconButtonTheme: IconButtonThemeData(
    style: IconButton.styleFrom(minimumSize: const Size.square(48)),
  ),
  filledButtonTheme: FilledButtonThemeData(
    style: FilledButton.styleFrom(minimumSize: const Size(64, 56)),
  ),
  outlinedButtonTheme: OutlinedButtonThemeData(
    style: OutlinedButton.styleFrom(minimumSize: const Size(64, 56)),
  ),
);

ThemeData partnerLightTheme() => partnerTheme(RzTheme.light());

ThemeData partnerDarkTheme() => partnerTheme(RzTheme.dark());
