// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'revisions4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Revisions4 _$Revisions4FromJson(Map<String, dynamic> json) => Revisions4(
  revision: (json['revision'] as num).toInt(),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => e as Map<String, dynamic>)
      .toList(),
  vatTotal: json['vat_total'] as String,
  taxRegime: json['tax_regime'] as String?,
  driver: json['driver'] as String,
  failureKind: json['failure_kind'] == null
      ? null
      : FiscalFailureKind.fromJson(json['failure_kind'] as String),
  error: json['error'] as String?,
  attempts: (json['attempts'] as num).toInt(),
  replacedBy: json['replaced_by'] == null
      ? null
      : ReplacedBy4.fromJson(json['replaced_by'] as Map<String, dynamic>),
  byRizqim: json['by_rizqim'] as bool,
  replacedAt: json['replaced_at'] as String,
);

Map<String, dynamic> _$Revisions4ToJson(Revisions4 instance) =>
    <String, dynamic>{
      'revision': instance.revision,
      'lines': instance.lines,
      'vat_total': instance.vatTotal,
      'tax_regime': instance.taxRegime,
      'driver': instance.driver,
      'failure_kind': instance.failureKind,
      'error': instance.error,
      'attempts': instance.attempts,
      'replaced_by': instance.replacedBy,
      'by_rizqim': instance.byRizqim,
      'replaced_at': instance.replacedAt,
    };
