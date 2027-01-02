// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff45.dart';

part 'holders13.g.dart';

@JsonSerializable()
class Holders13 {
  const Holders13({
    required this.mode,
    required this.staff,
    required this.amount,
  });

  factory Holders13.fromJson(Map<String, Object?> json) =>
      _$Holders13FromJson(json);

  final String mode;
  final Staff45? staff;
  final String amount;

  Map<String, Object?> toJson() => _$Holders13ToJson(this);
}
