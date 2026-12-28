// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data167.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data167 _$Data167FromJson(Map<String, dynamic> json) => Data167(
  available: json['available'] as bool,
  card: json['card'] == null
      ? null
      : Card.fromJson(json['card'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data167ToJson(Data167 instance) => <String, dynamic>{
  'available': instance.available,
  'card': instance.card,
};
