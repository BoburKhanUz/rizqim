// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data427.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data427 _$Data427FromJson(Map<String, dynamic> json) => Data427(
  businessDate: json['business_date'] as String,
  preparing: (json['preparing'] as List<dynamic>)
      .map((e) => Preparing.fromJson(e as Map<String, dynamic>))
      .toList(),
  ready: (json['ready'] as List<dynamic>)
      .map((e) => Ready.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data427ToJson(Data427 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'preparing': instance.preparing,
  'ready': instance.ready,
};
