// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data294.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data294 _$Data294FromJson(Map<String, dynamic> json) => Data294(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data294ToJson(Data294 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
