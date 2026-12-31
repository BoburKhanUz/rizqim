// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data405.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data405 _$Data405FromJson(Map<String, dynamic> json) => Data405(
  event: Event12.fromJson(json['event'] as Map<String, dynamic>),
  guests: Guests5.fromJson(json['guests'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines56.fromJson(e as Map<String, dynamic>))
      .toList(),
  packageTotal: json['package_total'] as String,
  hallTotal: json['hall_total'] as String,
  extrasTotal: json['extras_total'] as String,
  orders: Orders5.fromJson(json['orders'] as Map<String, dynamic>),
  total: json['total'] as String,
  advances: Advances4.fromJson(json['advances'] as Map<String, dynamic>),
  due: json['due'] as String,
  excess: json['excess'] as String,
  settlement: json['settlement'] == null
      ? null
      : Settlement6.fromJson(json['settlement'] as Map<String, dynamic>),
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings20.fromJson(e as Map<String, dynamic>))
      .toList(),
  refundEntries: (json['refund_entries'] as List<dynamic>)
      .map((e) => RefundEntries2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data405ToJson(Data405 instance) => <String, dynamic>{
  'event': instance.event,
  'guests': instance.guests,
  'lines': instance.lines,
  'package_total': instance.packageTotal,
  'hall_total': instance.hallTotal,
  'extras_total': instance.extrasTotal,
  'orders': instance.orders,
  'total': instance.total,
  'advances': instance.advances,
  'due': instance.due,
  'excess': instance.excess,
  'settlement': instance.settlement,
  'warnings': instance.warnings,
  'refund_entries': instance.refundEntries,
};
