// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delivered_count2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeliveredCount2 _$DeliveredCount2FromJson(Map<String, dynamic> json) =>
    DeliveredCount2(
      absolute: (json['absolute'] as num).toInt(),
      percent: (json['percent'] as num?)?.toInt(),
    );

Map<String, dynamic> _$DeliveredCount2ToJson(DeliveredCount2 instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
