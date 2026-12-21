// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'orders_count2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OrdersCount2 _$OrdersCount2FromJson(Map<String, dynamic> json) => OrdersCount2(
  absolute: (json['absolute'] as num).toInt(),
  percent: (json['percent'] as num?)?.toInt(),
);

Map<String, dynamic> _$OrdersCount2ToJson(OrdersCount2 instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
