// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data469.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data469 _$Data469FromJson(Map<String, dynamic> json) => Data469(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data469ToJson(Data469 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
