// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data166.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data166 _$Data166FromJson(Map<String, dynamic> json) => Data166(
  available: json['available'] as bool,
  card: json['card'] == null
      ? null
      : Card.fromJson(json['card'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data166ToJson(Data166 instance) => <String, dynamic>{
  'available': instance.available,
  'card': instance.card,
};
