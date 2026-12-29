// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data437.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data437 _$Data437FromJson(Map<String, dynamic> json) => Data437(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket10.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data437ToJson(Data437 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
