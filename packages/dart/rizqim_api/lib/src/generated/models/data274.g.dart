// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data274.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data274 _$Data274FromJson(Map<String, dynamic> json) => Data274(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data274ToJson(Data274 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
