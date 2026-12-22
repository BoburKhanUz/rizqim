// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data210.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data210 _$Data210FromJson(Map<String, dynamic> json) => Data210(
  period: Period11.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  summary: Summary6.fromJson(json['summary'] as Map<String, dynamic>),
  byStatus: Map<String, int>.from(json['by_status'] as Map),
  series: (json['series'] as List<dynamic>)
      .map((e) => Series3.fromJson(e as Map<String, dynamic>))
      .toList(),
  byChannel: (json['by_channel'] as List<dynamic>)
      .map((e) => ByChannel2.fromJson(e as Map<String, dynamic>))
      .toList(),
  byBranch: (json['by_branch'] as List<dynamic>)
      .map((e) => ByBranch.fromJson(e as Map<String, dynamic>))
      .toList(),
  byPaymentMethod: (json['by_payment_method'] as List<dynamic>)
      .map((e) => ByPaymentMethod2.fromJson(e as Map<String, dynamic>))
      .toList(),
  byOrderType: (json['by_order_type'] as List<dynamic>)
      .map((e) => ByOrderType2.fromJson(e as Map<String, dynamic>))
      .toList(),
  weekdays: (json['weekdays'] as List<dynamic>?)
      ?.map((e) => Weekdays.fromJson(e as Map<String, dynamic>))
      .toList(),
  heatmap: json['heatmap'] == null
      ? null
      : Heatmap.fromJson(json['heatmap'] as Map<String, dynamic>),
  hours: json['hours'] == null
      ? null
      : Hours3.fromJson(json['hours'] as Map<String, dynamic>),
  compare: json['compare'] as String?,
  previous: json['previous'] as Map<String, dynamic>?,
  delta: json['delta'] == null
      ? null
      : Delta3.fromJson(json['delta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data210ToJson(Data210 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'summary': instance.summary,
  'by_status': instance.byStatus,
  'series': instance.series,
  'by_channel': instance.byChannel,
  'by_branch': instance.byBranch,
  'by_payment_method': instance.byPaymentMethod,
  'by_order_type': instance.byOrderType,
  'weekdays': instance.weekdays,
  'heatmap': instance.heatmap,
  'hours': instance.hours,
  'compare': instance.compare,
  'previous': instance.previous,
  'delta': instance.delta,
};
