// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data199.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data199 _$Data199FromJson(Map<String, dynamic> json) => Data199(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data199ToJson(Data199 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
