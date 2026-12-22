// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows8 _$Rows8FromJson(Map<String, dynamic> json) => Rows8(
  hour: (json['hour'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  delivered: (json['delivered'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Rows8ToJson(Rows8 instance) => <String, dynamic>{
  'hour': instance.hour,
  'orders': instance.orders,
  'delivered': instance.delivered,
  'revenue': instance.revenue,
};
