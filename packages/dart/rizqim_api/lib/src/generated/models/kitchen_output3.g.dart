// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'kitchen_output3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

KitchenOutput3 _$KitchenOutput3FromJson(Map<String, dynamic> json) =>
    KitchenOutput3(
      stations: (json['stations'] as List<dynamic>)
          .map((e) => Stations13.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$KitchenOutput3ToJson(KitchenOutput3 instance) =>
    <String, dynamic>{'stations': instance.stations};
