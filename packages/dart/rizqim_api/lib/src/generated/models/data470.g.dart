// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data470.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data470 _$Data470FromJson(Map<String, dynamic> json) => Data470(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data470ToJson(Data470 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
