// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data467.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data467 _$Data467FromJson(Map<String, dynamic> json) => Data467(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data467ToJson(Data467 instance) => <String, dynamic>{
  'slots': instance.slots,
};
