// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data202.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data202 _$Data202FromJson(Map<String, dynamic> json) => Data202(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data202ToJson(Data202 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
