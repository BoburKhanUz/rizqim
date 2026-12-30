// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data158.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data158 _$Data158FromJson(Map<String, dynamic> json) => Data158(
  mode: Mode2.fromJson(json['mode'] as String),
  chosen: json['chosen'] == null
      ? null
      : Chosen.fromJson(json['chosen'] as String?),
  minOrderAmount: json['min_order_amount'] as String,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data158ToJson(Data158 instance) => <String, dynamic>{
  'mode': instance.mode,
  'chosen': instance.chosen,
  'min_order_amount': instance.minOrderAmount,
  'branches': instance.branches,
};
