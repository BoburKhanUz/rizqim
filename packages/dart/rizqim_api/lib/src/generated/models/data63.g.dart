// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data63.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data63 _$Data63FromJson(Map<String, dynamic> json) => Data63(
  total: json['total'] as String,
  paid: json['paid'] as String,
  unpaid: json['unpaid'] as String,
  deliveries: (json['deliveries'] as num).toInt(),
  cashCollected: json['cash_collected'] as String,
  days: (json['days'] as List<dynamic>)
      .map((e) => Days2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data63ToJson(Data63 instance) => <String, dynamic>{
  'total': instance.total,
  'paid': instance.paid,
  'unpaid': instance.unpaid,
  'deliveries': instance.deliveries,
  'cash_collected': instance.cashCollected,
  'days': instance.days,
};
