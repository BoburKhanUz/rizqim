// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data444.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data444 _$Data444FromJson(Map<String, dynamic> json) => Data444(
  businessDate: json['business_date'] as String,
  preparing: (json['preparing'] as List<dynamic>)
      .map((e) => Preparing2.fromJson(e as Map<String, dynamic>))
      .toList(),
  ready: (json['ready'] as List<dynamic>)
      .map((e) => Ready2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data444ToJson(Data444 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'preparing': instance.preparing,
  'ready': instance.ready,
};
