// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data236.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data236 _$Data236FromJson(Map<String, dynamic> json) => Data236(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data236ToJson(Data236 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
