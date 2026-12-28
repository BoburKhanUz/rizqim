// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data270.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data270 _$Data270FromJson(Map<String, dynamic> json) => Data270(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data270ToJson(Data270 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
