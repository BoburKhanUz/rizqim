// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data502.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data502 _$Data502FromJson(Map<String, dynamic> json) => Data502(
  businessDate: json['business_date'] as String,
  preparing: (json['preparing'] as List<dynamic>)
      .map((e) => Preparing2.fromJson(e as Map<String, dynamic>))
      .toList(),
  ready: (json['ready'] as List<dynamic>)
      .map((e) => Ready2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data502ToJson(Data502 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'preparing': instance.preparing,
  'ready': instance.ready,
};
