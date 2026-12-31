// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data415.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data415 _$Data415FromJson(Map<String, dynamic> json) => Data415(
  text: json['text'] as String,
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines58.fromJson(e as Map<String, dynamic>))
      .toList(),
  roomFee: json['room_fee'] == null
      ? null
      : RoomFee4.fromJson(json['room_fee'] as Map<String, dynamic>),
  channels: Channels4.fromJson(json['channels'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data415ToJson(Data415 instance) => <String, dynamic>{
  'text': instance.text,
  'lines': instance.lines,
  'room_fee': instance.roomFee,
  'channels': instance.channels,
};
