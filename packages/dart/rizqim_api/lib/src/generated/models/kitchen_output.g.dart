// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'kitchen_output.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

KitchenOutput _$KitchenOutputFromJson(Map<String, dynamic> json) =>
    KitchenOutput(
      stations: (json['stations'] as List<dynamic>)
          .map((e) => Stations.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$KitchenOutputToJson(KitchenOutput instance) =>
    <String, dynamic>{'stations': instance.stations};
