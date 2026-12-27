// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data35.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data35 _$Data35FromJson(Map<String, dynamic> json) => Data35(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data35ToJson(Data35 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'next_cursor': instance.nextCursor,
};
