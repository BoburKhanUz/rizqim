// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data30.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data30 _$Data30FromJson(Map<String, dynamic> json) => Data30(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$Data30ToJson(Data30 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
