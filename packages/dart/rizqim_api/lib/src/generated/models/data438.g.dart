// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data438.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data438 _$Data438FromJson(Map<String, dynamic> json) => Data438(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket10.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data438ToJson(Data438 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
