// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data220.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data220 _$Data220FromJson(Map<String, dynamic> json) => Data220(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data220ToJson(Data220 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
