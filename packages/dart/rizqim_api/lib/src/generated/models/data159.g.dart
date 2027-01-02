// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data159.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data159 _$Data159FromJson(Map<String, dynamic> json) => Data159(
  mode: Mode2.fromJson(json['mode'] as String),
  chosen: json['chosen'] == null
      ? null
      : Chosen.fromJson(json['chosen'] as String?),
  minOrderAmount: json['min_order_amount'] as String,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data159ToJson(Data159 instance) => <String, dynamic>{
  'mode': instance.mode,
  'chosen': instance.chosen,
  'min_order_amount': instance.minOrderAmount,
  'branches': instance.branches,
};
