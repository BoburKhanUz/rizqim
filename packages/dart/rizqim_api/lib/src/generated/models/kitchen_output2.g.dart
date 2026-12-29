// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'kitchen_output2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

KitchenOutput2 _$KitchenOutput2FromJson(Map<String, dynamic> json) =>
    KitchenOutput2(
      stations: (json['stations'] as List<dynamic>)
          .map((e) => Stations2.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$KitchenOutput2ToJson(KitchenOutput2 instance) =>
    <String, dynamic>{'stations': instance.stations};
