// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'report_basis.dart';

part 'period6.g.dart';

@JsonSerializable()
class Period6 {
  const Period6({
    required this.from,
    required this.to,
    required this.days,
    required this.timezone,
    required this.basis,
  });

  factory Period6.fromJson(Map<String, Object?> json) =>
      _$Period6FromJson(json);

  final String from;
  final String to;
  final int days;
  final String timezone;
  final ReportBasis basis;

  Map<String, Object?> toJson() => _$Period6ToJson(this);
}
