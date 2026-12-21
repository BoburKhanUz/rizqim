// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'revenue.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Revenue _$RevenueFromJson(Map<String, dynamic> json) => Revenue(
  absolute: json['absolute'] as String,
  percent: (json['percent'] as num?)?.toInt(),
);

Map<String, dynamic> _$RevenueToJson(Revenue instance) => <String, dynamic>{
  'absolute': instance.absolute,
  'percent': instance.percent,
};
