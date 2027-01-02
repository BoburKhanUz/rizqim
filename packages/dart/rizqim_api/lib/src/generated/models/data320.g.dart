// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data320.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data320 _$Data320FromJson(Map<String, dynamic> json) => Data320(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data320ToJson(Data320 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
