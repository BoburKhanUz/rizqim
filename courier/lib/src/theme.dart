import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// The Rizqim theme for the courier's phone: used outdoors, with one hand, often with gloves. Buttons and icon
/// buttons are at least 48 px, primary actions 56 px high.
ThemeData courierTheme(ThemeData base) => base.copyWith(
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

ThemeData courierLightTheme() => courierTheme(RzTheme.light());

ThemeData courierDarkTheme() => courierTheme(RzTheme.dark());
