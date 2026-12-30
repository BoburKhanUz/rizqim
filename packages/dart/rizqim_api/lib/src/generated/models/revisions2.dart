// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'fiscal_failure_kind.dart';
import 'replaced_by2.dart';

part 'revisions2.g.dart';

@JsonSerializable()
class Revisions2 {
  const Revisions2({
    required this.revision,
    required this.lines,
    required this.vatTotal,
    required this.taxRegime,
    required this.driver,
    required this.failureKind,
    required this.error,
    required this.attempts,
    required this.replacedBy,
    required this.byRizqim,
    required this.replacedAt,
  });

  factory Revisions2.fromJson(Map<String, Object?> json) =>
      _$Revisions2FromJson(json);

  final int revision;
  final List<Map<String, dynamic>> lines;
  @JsonKey(name: 'vat_total')
  final String vatTotal;
  @JsonKey(name: 'tax_regime')
  final String? taxRegime;
  final String driver;
  @JsonKey(name: 'failure_kind')
  final FiscalFailureKind? failureKind;
  final String? error;
  final int attempts;
  @JsonKey(name: 'replaced_by')
  final ReplacedBy2? replacedBy;
  @JsonKey(name: 'by_rizqim')
  final bool byRizqim;
  @JsonKey(name: 'replaced_at')
  final String replacedAt;

  Map<String, Object?> toJson() => _$Revisions2ToJson(this);
}
