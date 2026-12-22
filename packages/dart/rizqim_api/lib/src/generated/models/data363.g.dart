// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data363.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data363 _$Data363FromJson(Map<String, dynamic> json) => Data363(
  businessDate: json['business_date'] as String,
  preparing: (json['preparing'] as List<dynamic>)
      .map((e) => Preparing2.fromJson(e as Map<String, dynamic>))
      .toList(),
  ready: (json['ready'] as List<dynamic>)
      .map((e) => Ready2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data363ToJson(Data363 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'preparing': instance.preparing,
  'ready': instance.ready,
};
