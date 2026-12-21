// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'orders_count.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OrdersCount _$OrdersCountFromJson(Map<String, dynamic> json) => OrdersCount(
  absolute: (json['absolute'] as num).toInt(),
  percent: (json['percent'] as num?)?.toInt(),
);

Map<String, dynamic> _$OrdersCountToJson(OrdersCount instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
