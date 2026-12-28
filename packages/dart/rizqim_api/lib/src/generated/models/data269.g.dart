// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data269.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data269 _$Data269FromJson(Map<String, dynamic> json) => Data269(
  timezone: json['timezone'] as String,
  months: (json['months'] as num).toInt(),
  collecting: json['collecting'] as bool,
  computedAt: json['computed_at'] as String?,
  basis: ReportBasis.fromJson(json['basis'] as String),
  cohorts: (json['cohorts'] as List<dynamic>)
      .map((e) => Cohorts.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data269ToJson(Data269 instance) => <String, dynamic>{
  'timezone': instance.timezone,
  'months': instance.months,
  'collecting': instance.collecting,
  'computed_at': instance.computedAt,
  'basis': instance.basis,
  'cohorts': instance.cohorts,
};
