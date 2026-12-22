// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data200.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data200 _$Data200FromJson(Map<String, dynamic> json) => Data200(
  period: Period6.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  collecting: json['collecting'] as bool,
  computedAt: json['computed_at'] as String?,
  summary: Summary4.fromJson(json['summary'] as Map<String, dynamic>),
  anonymous: Anonymous.fromJson(json['anonymous'] as Map<String, dynamic>),
  months: (json['months'] as List<dynamic>)
      .map((e) => Months.fromJson(e as Map<String, dynamic>))
      .toList(),
  histogram: (json['histogram'] as List<dynamic>)
      .map((e) => Histogram.fromJson(e as Map<String, dynamic>))
      .toList(),
  top: (json['top'] as List<dynamic>?)
      ?.map((e) => Top.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data200ToJson(Data200 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'collecting': instance.collecting,
  'computed_at': instance.computedAt,
  'summary': instance.summary,
  'anonymous': instance.anonymous,
  'months': instance.months,
  'histogram': instance.histogram,
  'top': instance.top,
};
