// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data268.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data268 _$Data268FromJson(Map<String, dynamic> json) => Data268(
  period: Period6.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  collecting: json['collecting'] as bool,
  computedAt: json['computed_at'] as String?,
  summary: Summary6.fromJson(json['summary'] as Map<String, dynamic>),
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

Map<String, dynamic> _$Data268ToJson(Data268 instance) => <String, dynamic>{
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
