// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data483.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data483 _$Data483FromJson(Map<String, dynamic> json) => Data483(
  businessDate: json['business_date'] as String,
  preparing: (json['preparing'] as List<dynamic>)
      .map((e) => Preparing2.fromJson(e as Map<String, dynamic>))
      .toList(),
  ready: (json['ready'] as List<dynamic>)
      .map((e) => Ready2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data483ToJson(Data483 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'preparing': instance.preparing,
  'ready': instance.ready,
};
