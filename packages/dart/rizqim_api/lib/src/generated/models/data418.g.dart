// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data418.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data418 _$Data418FromJson(Map<String, dynamic> json) => Data418(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data418ToJson(Data418 instance) => <String, dynamic>{
  'slots': instance.slots,
};
