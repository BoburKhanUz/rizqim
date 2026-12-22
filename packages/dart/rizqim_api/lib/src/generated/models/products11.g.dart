// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'products11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Products11 _$Products11FromJson(Map<String, dynamic> json) => Products11(
  productId: (json['product_id'] as num).toInt(),
  stationId: (json['station_id'] as num).toInt(),
);

Map<String, dynamic> _$Products11ToJson(Products11 instance) =>
    <String, dynamic>{
      'product_id': instance.productId,
      'station_id': instance.stationId,
    };
