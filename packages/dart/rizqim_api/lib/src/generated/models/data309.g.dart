// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data309.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data309 _$Data309FromJson(Map<String, dynamic> json) => Data309(
  branchId: (json['branch_id'] as num).toInt(),
  from: json['from'] as String,
  to: json['to'] as String,
  events: (json['events'] as List<dynamic>)
      .map((e) => Events4.fromJson(e as Map<String, dynamic>))
      .toList(),
  dishes: (json['dishes'] as List<dynamic>)
      .map((e) => Dishes6.fromJson(e as Map<String, dynamic>))
      .toList(),
  osh: Osh4.fromJson(json['osh'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data309ToJson(Data309 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'from': instance.from,
  'to': instance.to,
  'events': instance.events,
  'dishes': instance.dishes,
  'osh': instance.osh,
};
