// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data149.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data149 _$Data149FromJson(Map<String, dynamic> json) => Data149(
  mode: Mode2.fromJson(json['mode'] as String),
  chosen: json['chosen'] == null
      ? null
      : Chosen.fromJson(json['chosen'] as String?),
  minOrderAmount: json['min_order_amount'] as String,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data149ToJson(Data149 instance) => <String, dynamic>{
  'mode': instance.mode,
  'chosen': instance.chosen,
  'min_order_amount': instance.minOrderAmount,
  'branches': instance.branches,
};
