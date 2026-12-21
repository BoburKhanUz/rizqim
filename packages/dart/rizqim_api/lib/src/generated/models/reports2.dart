// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'reports2.g.dart';

@JsonSerializable()
class Reports2 {
  const Reports2({
    required this.app,
    this.type,
    this.message,
    this.stack,
    this.release,
    this.platform,
    this.path,
    this.context,
  });

  factory Reports2.fromJson(Map<String, Object?> json) =>
      _$Reports2FromJson(json);

  final String app;
  final String? type;
  final String? message;
  final String? stack;
  final String? release;
  final String? platform;
  final String? path;
  final Map<String, dynamic>? context;

  Map<String, Object?> toJson() => _$Reports2ToJson(this);
}
