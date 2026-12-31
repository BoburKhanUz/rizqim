// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data464.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data464 _$Data464FromJson(Map<String, dynamic> json) => Data464(
  businessDate: json['business_date'] as String,
  preparing: (json['preparing'] as List<dynamic>)
      .map((e) => Preparing.fromJson(e as Map<String, dynamic>))
      .toList(),
  ready: (json['ready'] as List<dynamic>)
      .map((e) => Ready.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data464ToJson(Data464 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'preparing': instance.preparing,
  'ready': instance.ready,
};
