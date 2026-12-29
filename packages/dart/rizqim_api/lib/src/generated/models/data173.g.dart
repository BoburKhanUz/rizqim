// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data173.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data173 _$Data173FromJson(Map<String, dynamic> json) => Data173(
  available: json['available'] as bool,
  card: json['card'] == null
      ? null
      : Card.fromJson(json['card'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data173ToJson(Data173 instance) => <String, dynamic>{
  'available': instance.available,
  'card': instance.card,
};
