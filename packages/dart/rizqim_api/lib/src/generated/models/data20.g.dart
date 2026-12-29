// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data20.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data20 _$Data20FromJson(Map<String, dynamic> json) => Data20(
  total: json['total'] as String,
  deliveries: (json['deliveries'] as num).toInt(),
  cashCollected: json['cash_collected'] as String,
  days: (json['days'] as List<dynamic>)
      .map((e) => Days.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data20ToJson(Data20 instance) => <String, dynamic>{
  'total': instance.total,
  'deliveries': instance.deliveries,
  'cash_collected': instance.cashCollected,
  'days': instance.days,
};
