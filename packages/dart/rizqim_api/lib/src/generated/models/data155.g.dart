// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data155.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data155 _$Data155FromJson(Map<String, dynamic> json) => Data155(
  available: json['available'] as bool,
  card: json['card'] == null
      ? null
      : Card.fromJson(json['card'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data155ToJson(Data155 instance) => <String, dynamic>{
  'available': instance.available,
  'card': instance.card,
};
