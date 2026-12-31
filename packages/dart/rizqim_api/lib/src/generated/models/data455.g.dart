// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data455.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data455 _$Data455FromJson(Map<String, dynamic> json) => Data455(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data455ToJson(Data455 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
