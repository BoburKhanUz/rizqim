// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data462.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data462 _$Data462FromJson(Map<String, dynamic> json) => Data462(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data462ToJson(Data462 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
