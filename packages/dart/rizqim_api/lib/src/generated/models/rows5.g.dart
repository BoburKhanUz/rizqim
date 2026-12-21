// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows5 _$Rows5FromJson(Map<String, dynamic> json) => Rows5(
  hour: (json['hour'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  delivered: (json['delivered'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Rows5ToJson(Rows5 instance) => <String, dynamic>{
  'hour': instance.hour,
  'orders': instance.orders,
  'delivered': instance.delivered,
  'revenue': instance.revenue,
};
