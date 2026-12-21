// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'reports.g.dart';

@JsonSerializable()
class Reports {
  const Reports({
    required this.app,
    this.type,
    this.message,
    this.stack,
    this.release,
    this.platform,
    this.path,
    this.context,
  });

  factory Reports.fromJson(Map<String, Object?> json) =>
      _$ReportsFromJson(json);

  final String app;
  final String? type;
  final String? message;
  final String? stack;
  final String? release;
  final String? platform;
  final String? path;
  final Map<String, dynamic>? context;

  Map<String, Object?> toJson() => _$ReportsToJson(this);
}
