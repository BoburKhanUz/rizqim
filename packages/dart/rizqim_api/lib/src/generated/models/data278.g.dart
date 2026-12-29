// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data278.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data278 _$Data278FromJson(Map<String, dynamic> json) => Data278(
  queued: json['queued'] as bool,
  businessDate: json['business_date'] as String,
  chats: (json['chats'] as num).toInt(),
);

Map<String, dynamic> _$Data278ToJson(Data278 instance) => <String, dynamic>{
  'queued': instance.queued,
  'business_date': instance.businessDate,
  'chats': instance.chats,
};
